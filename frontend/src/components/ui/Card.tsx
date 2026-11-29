import type { ComponentPropsWithRef, ReactElement } from "react";
import { cn } from "./cn";

/**
 * White panel with the app's card border and shadow. Padding and overflow vary
 * per screen (`p-5`, `p-6`, `overflow-hidden` for sectioned cards), so they go
 * in `className`.
 */
export function Card({
  className,
  ...props
}: ComponentPropsWithRef<"div">): ReactElement {
  return (
    <div
      className={cn(
        "bg-surface rounded-xl shadow-sm border border-line-subtle",
        className,
      )}
      {...props}
    />
  );
}
