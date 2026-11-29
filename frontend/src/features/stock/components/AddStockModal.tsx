import { useEffect } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import type {
  LocationResponse,
  ProductResponse,
} from "../../../api/generated/models";
import { FormActions } from "../../../components/FormActions";
import { Modal } from "../../../components/Modal";
import { Input, Select } from "../../../components/ui/controls";
import { Field } from "../../../components/ui/Field";

interface AddStockFormData {
  productId: string;
  locationId: string;
  quantity: number;
  bestBefore: string;
}

interface AddStockModalProps {
  products: ProductResponse[];
  locations: LocationResponse[];
  preselectedProduct?: ProductResponse;
  onSubmit: (data: AddStockFormData) => void;
  onClose: () => void;
  isSubmitting?: boolean;
}

/** Mirrors AddStockRequest::MAX_QUANTITY (checked by src/test/apiLimits.test.ts). */
export const ADD_STOCK_QUANTITY_MAX = 50;

export function AddStockModal({
  products,
  locations,
  preselectedProduct,
  onSubmit,
  onClose,
  isSubmitting,
}: AddStockModalProps) {
  const { t } = useTranslation();
  const {
    register,
    handleSubmit,
    watch,
    setValue,
    formState: { errors },
  } = useForm<AddStockFormData>({
    defaultValues: {
      productId: preselectedProduct?.id ?? "",
      locationId: preselectedProduct?.default_location.id ?? "",
      quantity: 1,
      bestBefore: "",
    },
  });

  const selectedProductId = watch("productId");

  // The modal is mounted per open, so `defaultValues` already covers the
  // preselected product; only a later product change needs to move the location.
  useEffect(() => {
    const product = products.find((p) => p.id === selectedProductId);
    if (product) setValue("locationId", product.default_location.id);
  }, [selectedProductId, products, setValue]);

  return (
    <Modal title={t("addStock.title")} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
        <Field
          id="add-product"
          label={t("addStock.product")}
          error={errors.productId?.message}
        >
          <Select
            {...register("productId", {
              required: t("addStock.productRequired"),
            })}
          >
            <option value="">{t("addStock.selectProduct")}</option>
            {products.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </Select>
        </Field>

        <Field
          id="add-location"
          label={t("addStock.location")}
          error={errors.locationId?.message}
        >
          <Select
            {...register("locationId", {
              required: t("addStock.locationRequired"),
            })}
          >
            <option value="">{t("addStock.selectLocation")}</option>
            {locations.map((l) => (
              <option key={l.id} value={l.id}>
                {l.name}
              </option>
            ))}
          </Select>
        </Field>

        <div className="grid grid-cols-2 gap-4">
          <Field
            id="add-quantity"
            label={t("addStock.quantity")}
            error={errors.quantity?.message}
          >
            <Input
              type="number"
              min="1"
              max={ADD_STOCK_QUANTITY_MAX}
              {...register("quantity", {
                required: t("addStock.quantityRequired"),
                min: { value: 1, message: t("addStock.quantityMin") },
                max: {
                  value: ADD_STOCK_QUANTITY_MAX,
                  message: t("addStock.quantityMax"),
                },
                valueAsNumber: true,
              })}
            />
          </Field>
          <Field id="add-expiry" label={t("addStock.bestBefore")}>
            <Input type="date" {...register("bestBefore")} />
          </Field>
        </div>

        <FormActions
          onCancel={onClose}
          isSubmitting={isSubmitting ?? false}
          submitLabel={t("common.add")}
          submittingLabel={t("common.adding")}
        />
      </form>
    </Modal>
  );
}

export type { AddStockFormData };
