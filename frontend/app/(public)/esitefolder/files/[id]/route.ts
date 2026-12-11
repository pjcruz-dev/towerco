import { tenantDomainFromBrowserHostname } from "@/lib/tenant/resolve-tenant-domain";

const FILE_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export async function GET(request: Request, context: { params: Promise<{ id: string }> }) {
  const { id } = await context.params;
  if (!FILE_ID.test(id)) {
    return new Response("This file is not available.", { status: 404 });
  }

  const host = request.headers.get("x-forwarded-host") ?? request.headers.get("host") ?? "";
  const domain = tenantDomainFromBrowserHostname(host.split(":")[0] ?? "");
  if (!domain) {
    return new Response("This file is not available.", { status: 404 });
  }

  const api = process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://localhost:8000/api/v1";
  let upstream: Response;
  try {
    upstream = await fetch(`${api.replace(/\/$/, "")}/public/esitefolder/files/${id}`, {
      headers: {
        Accept: "application/pdf",
        "X-Tenant-Domain": domain,
      },
      cache: "no-store",
    });
  } catch {
    return new Response("This file is not available.", { status: 503 });
  }

  if (!upstream.ok) {
    return new Response("This file is not available.", { status: upstream.status === 404 ? 404 : 403 });
  }

  const disposition = upstream.headers.get("content-disposition") ?? "inline";
  return new Response(upstream.body, {
    headers: {
      "Content-Type": "application/pdf",
      "Content-Disposition": disposition.includes("filename") ? disposition : "inline",
      "X-Content-Type-Options": "nosniff",
      "Cache-Control": "private, max-age=60",
    },
  });
}
