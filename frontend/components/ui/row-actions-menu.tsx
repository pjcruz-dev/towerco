"use client";

import Link from "next/link";
import { MoreVertical } from "lucide-react";
import type { ReactNode } from "react";

import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLinkItem,
  DropdownMenuSeparator,
  DropdownMenuSub,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { cn } from "@/lib/utils";

export type RowActionSubItem = {
  key: string;
  label: ReactNode;
  onSelect?: () => void;
  disabled?: boolean;
  icon?: ReactNode;
  hidden?: boolean;
};

export type RowActionItem =
  | {
      type?: "item";
      key: string;
      label: ReactNode;
      onSelect?: () => void;
      href?: string;
      disabled?: boolean;
      destructive?: boolean;
      icon?: ReactNode;
      hidden?: boolean;
      helpId?: string;
    }
  | {
      type: "separator";
      key: string;
      hidden?: boolean;
    }
  | {
      type: "submenu";
      key: string;
      label: ReactNode;
      items: RowActionSubItem[];
      hidden?: boolean;
    };

type Props = {
  items: RowActionItem[];
  align?: "start" | "center" | "end";
  disabled?: boolean;
  label?: string;
  className?: string;
  /** Optional primary control shown before the kebab (e.g. Manage). */
  leading?: ReactNode;
  /** Keep the menu open. Used while a tour step points at an item inside it. */
  open?: boolean;
};

export function RowActionsMenu({
  items,
  align = "end",
  disabled = false,
  label = "More actions",
  className,
  leading,
  open,
}: Props) {
  const visible = items.filter((item) => !item.hidden);
  if (visible.length === 0 && !leading) {
    return null;
  }

  return (
    <div
      className={cn("inline-flex items-center justify-end gap-1", className)}
      onClick={(event) => event.stopPropagation()}
    >
      {leading}
      {visible.length > 0 ? (
        <DropdownMenu {...(open === undefined ? {} : { open, onOpenChange: () => undefined })}>
          <DropdownMenuTrigger
            disabled={disabled}
            render={
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="size-8 rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label={label}
              >
                <MoreVertical className="size-4" />
                <span className="sr-only">{label}</span>
              </Button>
            }
          />
          <DropdownMenuContent align={align} className="min-w-[11rem]">
            {visible.map((item) => {
              if (item.type === "separator") {
                return <DropdownMenuSeparator key={item.key} />;
              }

              if (item.type === "submenu") {
                const subItems = item.items.filter((subItem) => !subItem.hidden);
                if (subItems.length === 0) {
                  return null;
                }
                return (
                  <DropdownMenuSub key={item.key} label={item.label}>
                    {subItems.map((subItem) => (
                      <DropdownMenuItem
                        key={subItem.key}
                        disabled={subItem.disabled}
                        onClick={() => subItem.onSelect?.()}
                      >
                        {subItem.icon}
                        {subItem.label}
                      </DropdownMenuItem>
                    ))}
                  </DropdownMenuSub>
                );
              }

              if (item.href) {
                const external = /^https?:\/\//i.test(item.href);
                if (external) {
                  return (
                    <DropdownMenuLinkItem
                      key={item.key}
                      href={item.href}
                      closeOnClick
                      target="_blank"
                      rel="noopener noreferrer"
                      data-help={item.helpId}
                    >
                      {item.icon}
                      {item.label}
                    </DropdownMenuLinkItem>
                  );
                }

                return (
                  <DropdownMenuLinkItem
                    key={item.key}
                    closeOnClick
                    data-help={item.helpId}
                    render={<Link href={item.href} prefetch={false} />}
                  >
                    {item.icon}
                    {item.label}
                  </DropdownMenuLinkItem>
                );
              }

              return (
                <DropdownMenuItem
                  key={item.key}
                  disabled={item.disabled}
                  destructive={item.destructive}
                  onClick={() => item.onSelect?.()}
                >
                  {item.icon}
                  {item.label}
                </DropdownMenuItem>
              );
            })}
          </DropdownMenuContent>
        </DropdownMenu>
      ) : null}
    </div>
  );
}
