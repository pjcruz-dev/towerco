import { request as httpRequest, type IncomingMessage } from "node:http";
import { Readable } from "node:stream";

import { tenantDomainFromBrowserHostname } from "@/lib/tenant/resolve-tenant-domain";

const FILE_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export async function GET(request: Request, context: { params: Promise<{ id: string }> }) {
  const { id } = await context.params;
  if (!FILE_ID.test(id)) {
    return unavailable();
  }

  const host = request.headers.get("x-forwarded-host") ?? request.headers.get("host") ?? "";
  const domain = tenantDomainFromBrowserHostname(host.split(":")[0] ?? "");
  if (!domain) {
    return unavailable();
  }

  let upstream: Response;
  try {
    upstream = await fetchPublicFile(domain, id);
  } catch {
    return unavailable();
  }

  if (!upstream.ok || !upstream.body) {
    return unavailable();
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

function unavailable(): Response {
  return new Response("This file is not available.", {
    status: 404,
    headers: { "Content-Type": "text/plain; charset=UTF-8", "Cache-Control": "no-store" },
  });
}

/**
 * The browser API base is often a relative `/api/v1`. A server fetch needs an absolute
 * URL, and the API identifies the tenant from the Host header on that call.
 */
function fetchPublicFile(domain: string, id: string): Promise<Response> {
  const configured = (process.env.NEXT_PUBLIC_API_BASE_URL ?? "").trim();
  const path = `/public/esitefolder/files/${id}`;
  if (configured.startsWith("http://") || configured.startsWith("https://")) {
    return fetch(`${configured.replace(/\/$/, "")}${path}`, {
      headers: {
        Accept: "application/pdf",
        "X-Tenant-Domain": domain,
        Origin: `https://${domain}`,
      },
      cache: "no-store",
    });
  }

  const prefix = configured.startsWith("/") ? configured.replace(/\/$/, "") : "/api/v1";
  const hostname = process.env.TOWEROS_DOCKER === "1" ? "api" : "127.0.0.1";

  return new Promise((resolve, reject) => {
    const upstream = httpRequest(
      {
        hostname,
        port: 8000,
        path: `${prefix}${path}`,
        method: "GET",
        headers: {
          Host: domain,
          Accept: "application/pdf",
          "X-Forwarded-Proto": "https",
        },
      },
      (incoming) => {
        resolve(responseFromIncoming(incoming));
      },
    );
    upstream.on("error", reject);
    upstream.end();
  });
}

function responseFromIncoming(incoming: IncomingMessage): Response {
  const status = incoming.statusCode ?? 502;
  const type = incoming.headers["content-type"];
  const disposition = incoming.headers["content-disposition"];
  const headers = new Headers();
  if (typeof type === "string") headers.set("Content-Type", type);
  if (typeof disposition === "string") headers.set("Content-Disposition", disposition);
  return new Response(Readable.toWeb(incoming) as ReadableStream, { status, headers });
}
