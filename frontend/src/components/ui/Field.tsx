import {
  createContext,
  type ReactElement,
  type ReactNode,
  useContext,
  useId,
} from "react";
import { cn } from "./cn";

interface FieldContextValue {
  id: string;
  invalid: boolean;
  describedBy: string | undefined;
}

const FieldContext = createContext<FieldContextValue | null>(null);

interface FieldProps {
  label: ReactNode;
  /** Exactly one `Input`, `Select` or `Textarea`; it picks up id and aria wiring from the field. */
  children: ReactNode;
  /** Validation message, e.g. RHF `errors.name?.message`. Marks the control invalid. */
  error?: string;
  /** Helper text shown under the control. */
  hint?: ReactNode;
  /** Control id. Defaults to a generated one; pass it when something else must reference the control. */
  id?: string;
  /** Wrapper layout classes (grid placement, spacing). */
  className?: string;
}

/**
 * Label + control + hint + error for one form field. The control inside reads
 * its `id`, `aria-invalid` and `aria-describedby` from here, so the label,
 * error text and hint are always wired to it.
 */
export function Field({
  label,
  children,
  error,
  hint,
  id,
  className,
}: FieldProps): ReactElement {
  const generatedId = useId();
  const controlId = id ?? generatedId;
  const hintId = hint ? `${controlId}-hint` : undefined;
  const errorId = error ? `${controlId}-error` : undefined;
  const describedBy = [hintId, errorId].filter(Boolean).join(" ") || undefined;

  return (
    <div className={className}>
      <label
        htmlFor={controlId}
        className="block text-sm font-medium text-ink-soft mb-1"
      >
        {label}
      </label>
      <FieldContext
        value={{ id: controlId, invalid: Boolean(error), describedBy }}
      >
        {children}
      </FieldContext>
      {hint && (
        <p id={hintId} className="mt-1 text-sm text-ink-muted">
          {hint}
        </p>
      )}
      {error && (
        <p id={errorId} className="mt-1 text-sm text-danger-strong">
          {error}
        </p>
      )}
    </div>
  );
}

interface FieldControlAttributes {
  id?: string;
  "aria-invalid"?: boolean | "true" | "false" | "grammar" | "spelling";
  "aria-describedby"?: string;
}

/**
 * Fills a control's `id` / `aria-invalid` / `aria-describedby` from the
 * enclosing `Field`. Explicit props win; outside a `Field` props pass through.
 */
export function useFieldControl<P extends FieldControlAttributes>(props: P): P {
  const field = useContext(FieldContext);
  if (!field) return props;
  return {
    ...props,
    id: props.id ?? field.id,
    "aria-invalid": props["aria-invalid"] ?? (field.invalid || undefined),
    "aria-describedby":
      cn(field.describedBy, props["aria-describedby"]) || undefined,
  };
}
