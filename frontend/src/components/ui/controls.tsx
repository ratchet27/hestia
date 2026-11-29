import {
  type ComponentPropsWithRef,
  type ReactElement,
  type ReactNode,
  useId,
} from "react";
import { Icons } from "../Icons";
import { cn } from "./cn";
import { useFieldControl } from "./Field";

/**
 * One look for every text-like control. The error state keys off
 * `aria-invalid`, which `Field` sets, so there is no separate `invalid` prop.
 */
const controlClass =
  "w-full border border-line rounded-lg focus:outline-none focus:ring-2 focus:ring-brand disabled:opacity-50 aria-invalid:border-danger aria-invalid:focus:ring-danger";

type ControlSize = "md" | "sm";

const sizeClass: Record<ControlSize, string> = {
  md: "px-4 py-2",
  sm: "px-2 py-1 text-sm", // dense rows: inline rename, ingredient lines
};

interface SizeProp {
  /** `sm` is the compact variant for dense rows. Replaces the native `size` attribute. */
  size?: ControlSize;
}

type InputProps = Omit<ComponentPropsWithRef<"input">, "size"> & SizeProp;
type SelectProps = Omit<ComponentPropsWithRef<"select">, "size"> & SizeProp;
type TextareaProps = ComponentPropsWithRef<"textarea">;

/** Native `<input>`; spread RHF `register()` straight onto it. `className` is for layout only. */
export function Input({
  size = "md",
  className,
  ...props
}: InputProps): ReactElement {
  return (
    <input
      {...useFieldControl(props)}
      className={cn(controlClass, sizeClass[size], className)}
    />
  );
}

/** Native `<select>`; pass `<option>`s as children. `className` is for layout only. */
export function Select({
  size = "md",
  className,
  ...props
}: SelectProps): ReactElement {
  return (
    <select
      {...useFieldControl(props)}
      className={cn(controlClass, sizeClass[size], className)}
    />
  );
}

/** Native `<textarea>`. `className` is for layout only. */
export function Textarea({ className, ...props }: TextareaProps): ReactElement {
  return (
    <textarea
      {...useFieldControl(props)}
      className={cn(controlClass, sizeClass.md, className)}
    />
  );
}

/**
 * Search box: an `Input` with a magnifier on the left. `className` goes on the
 * wrapper (width, flex), because the input itself always fills it; to give it a
 * fixed width, wrap it in a sized element.
 */
export function SearchInput({
  className,
  ...props
}: Omit<InputProps, "size">): ReactElement {
  return (
    <div className={cn("relative", className)}>
      <span className="absolute left-3 top-1/2 -translate-y-1/2 text-ink-muted pointer-events-none">
        <Icons.Search />
      </span>
      <input
        type="text"
        {...useFieldControl(props)}
        className={cn(controlClass, "pl-10 pr-4 py-2")}
      />
    </div>
  );
}

interface CheckboxProps
  extends Omit<ComponentPropsWithRef<"input">, "type" | "size"> {
  label: ReactNode;
  /** Wrapper layout classes. */
  className?: string;
}

/**
 * Checkbox with its label to the right; spread RHF `register()` onto it. Not
 * wrapped in `Field` (the label sits beside the box, not above it), so it owns
 * its own `id`/`htmlFor` pairing. `className` is for layout only.
 */
export function Checkbox({
  label,
  id,
  className,
  ...props
}: CheckboxProps): ReactElement {
  const generatedId = useId();
  const controlId = id ?? generatedId;
  return (
    <div className={cn("flex items-center gap-2", className)}>
      <input
        {...props}
        type="checkbox"
        id={controlId}
        className="w-4 h-4 text-brand border-line rounded focus:ring-brand"
      />
      <label htmlFor={controlId} className="text-sm font-medium text-ink-soft">
        {label}
      </label>
    </div>
  );
}
