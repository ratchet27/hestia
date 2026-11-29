import type { ComponentPropsWithRef, ReactElement } from "react";
import { cn } from "./cn";
import { useFieldControl } from "./Field";

/**
 * One look for every text-like control. The error state keys off
 * `aria-invalid`, which `Field` sets, so there is no separate `invalid` prop.
 */
const controlClass =
  "w-full px-4 py-2 border border-line rounded-lg focus:outline-none focus:ring-2 focus:ring-brand disabled:opacity-50 aria-invalid:border-danger aria-invalid:focus:ring-danger";

type InputProps = ComponentPropsWithRef<"input">;
type SelectProps = ComponentPropsWithRef<"select">;
type TextareaProps = ComponentPropsWithRef<"textarea">;

/** Native `<input>`; spread RHF `register()` straight onto it. `className` is for layout only. */
export function Input({ className, ...props }: InputProps): ReactElement {
  return (
    <input
      {...useFieldControl(props)}
      className={cn(controlClass, className)}
    />
  );
}

/** Native `<select>`; pass `<option>`s as children. `className` is for layout only. */
export function Select({ className, ...props }: SelectProps): ReactElement {
  return (
    <select
      {...useFieldControl(props)}
      className={cn(controlClass, className)}
    />
  );
}

/** Native `<textarea>`. `className` is for layout only. */
export function Textarea({ className, ...props }: TextareaProps): ReactElement {
  return (
    <textarea
      {...useFieldControl(props)}
      className={cn(controlClass, className)}
    />
  );
}
