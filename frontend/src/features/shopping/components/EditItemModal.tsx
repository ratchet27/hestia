import { type FormEvent, type ReactElement, useState } from "react";
import { useTranslation } from "react-i18next";
import type { ShoppingItemResponse } from "@/api/generated/models";
import { FormActions } from "@/components/FormActions";
import { Modal } from "@/components/Modal";
import { Input } from "@/components/ui/controls";
import { Field } from "@/components/ui/Field";

interface EditItemModalProps {
  item: ShoppingItemResponse;
  onClose: () => void;
  onSave: (id: string, amount: number, note: string) => void;
  isSaving?: boolean;
}

/**
 * Keyed on item.id by the parent, so each opened item mounts a fresh form and
 * the initial values come straight from props (no prop→state sync effect).
 */
export function EditItemModal({
  item,
  onClose,
  onSave,
  isSaving = false,
}: EditItemModalProps): ReactElement {
  const { t } = useTranslation();
  const [amount, setAmount] = useState(item.amount);
  const [note, setNote] = useState(item.note ?? "");

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (amount > 0) {
      onSave(item.id, amount, note);
    }
  };

  return (
    <Modal title={item.name} onClose={onClose}>
      <form onSubmit={handleSubmit}>
        <div className="space-y-4">
          <Field id="amount" label={t("shopping.edit.amount")}>
            <Input
              type="number"
              min="1"
              value={amount}
              onChange={(e) => setAmount(Number(e.target.value))}
            />
          </Field>

          <Field id="note" label={t("shopping.edit.note")}>
            <Input
              type="text"
              value={note}
              onChange={(e) => setNote(e.target.value)}
              placeholder={t("shopping.edit.notePlaceholder")}
            />
          </Field>
        </div>

        <FormActions
          onCancel={onClose}
          isSubmitting={isSaving}
          submitLabel={t("shopping.edit.save")}
          submittingLabel={t("shopping.edit.saving")}
          submitDisabled={amount < 1}
        />
      </form>
    </Modal>
  );
}
