import type { ComponentPropsWithRef, ReactElement } from "react";
import { cn } from "./cn";

type ButtonVariant =
  | "primary" // main action: submit, add
  | "secondary" // outline: cancel, back
  | "dark" // page-level "new …" actions
  | "success" // mark done / bought
  | "danger" // confirm a destructive action
  | "danger-outline" // first step of a destructive action
  | "link" // inline text action ("show all", "add")
  | "ghost"; // icon-only remove/dismiss (✕); grey, red on hover

type ButtonSize = "md" | "sm";

interface ButtonProps extends ComponentPropsWithRef<"button"> {
  variant?: ButtonVariant;
  /** Ignored by `link` and `ghost`, which have no box. */
  size?: ButtonSize;
}

const variantClass: Record<ButtonVariant, string> = {
  primary: "bg-brand text-white hover:bg-brand-strong",
  // Filled, not transparent: on a muted panel (e.g. a card footer) a transparent
  // button would hover to the panel's own colour and show no feedback.
  secondary: "border border-line bg-surface hover:bg-surface-muted",
  dark: "bg-ink text-white hover:bg-ink-soft",
  success: "bg-success text-white hover:bg-success-strong",
  danger: "bg-danger text-white hover:bg-danger-strong",
  "danger-outline":
    "text-danger-strong border border-danger-line hover:bg-danger-subtle",
  link: "text-sm text-brand-strong hover:underline",
  ghost: "text-ink-muted hover:text-danger disabled:hover:text-ink-muted",
};

const sizeClass: Record<ButtonSize, string> = {
  md: "px-4 py-2",
  sm: "px-3 py-1 text-sm",
};

/**
 * Native `<button>` with one of the app's button styles. Defaults to
 * `type="button"` so it never submits a form by accident; pass
 * `type="submit"` explicitly. `className` is for layout only (`flex-1`,
 * `w-full`, margins).
 */
export function Button({
  variant = "primary",
  size = "md",
  type = "button",
  className,
  ...props
}: ButtonProps): ReactElement {
  return (
    <button
      type={type}
      className={cn(
        "inline-flex items-center justify-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed",
        variant !== "link" &&
          variant !== "ghost" &&
          cn("rounded-lg", sizeClass[size]),
        variantClass[variant],
        className,
      )}
      {...props}
    />
  );
}
