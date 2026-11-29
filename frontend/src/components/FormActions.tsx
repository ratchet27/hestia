import { type ReactElement, useState } from "react";
import { useTranslation } from "react-i18next";
import { Button } from "./ui/Button";

interface FormActionsProps {
  onCancel: () => void;
  isSubmitting: boolean;
  submitLabel: string;
  submittingLabel: string;
  /** When set, a two-step "Delete → confirm" block renders below the main row. */
  onDelete?: () => void;
  isDeleting?: boolean;
  deleteLabel?: string;
  deletingLabel?: string;
  submitDisabled?: boolean;
}

/**
 * Cancel / submit row (plus the optional two-step delete) shared by every form
 * so keyboard and disabled behaviour cannot drift between features.
 */
export function FormActions({
  onCancel,
  isSubmitting,
  submitLabel,
  submittingLabel,
  onDelete,
  isDeleting = false,
  deleteLabel,
  deletingLabel,
  submitDisabled = false,
}: FormActionsProps): ReactElement {
  const { t } = useTranslation();
  const [confirmingDelete, setConfirmingDelete] = useState(false);
  const busy = isSubmitting || isDeleting;

  return (
    <>
      <div className="flex gap-3 mt-6">
        <Button
          variant="secondary"
          onClick={onCancel}
          disabled={busy}
          className="flex-1"
        >
          {t("common.cancel")}
        </Button>
        <Button
          type="submit"
          disabled={busy || submitDisabled}
          className="flex-1"
        >
          {isSubmitting ? submittingLabel : submitLabel}
        </Button>
      </div>

      {onDelete && (
        <div className="border-t border-stone-200 pt-4 mt-4">
          {confirmingDelete ? (
            <div className="flex gap-3">
              <Button
                variant="secondary"
                onClick={() => setConfirmingDelete(false)}
                disabled={isDeleting}
                className="flex-1"
              >
                {t("common.cancel")}
              </Button>
              <Button
                variant="danger"
                onClick={onDelete}
                disabled={isDeleting}
                className="flex-1"
              >
                {isDeleting ? deletingLabel : deleteLabel}
              </Button>
            </div>
          ) : (
            <Button
              variant="danger-outline"
              onClick={() => setConfirmingDelete(true)}
              className="w-full"
            >
              {deleteLabel}
            </Button>
          )}
        </div>
      )}
    </>
  );
}
