import { type ReactElement, useState } from "react";
import { useForm } from "react-hook-form";
import toast from "react-hot-toast";
import { useTranslation } from "react-i18next";
import { ApiError } from "../../api/client";
import { errorMessage, reportError } from "../../api/errors";
import type {
  ProductResponse,
  SaveProductRequest,
} from "../../api/generated/models";
import { FormActions } from "../../components/FormActions";

interface ProductFormProps {
  product?: ProductResponse;
  initialBarcode?: string;
  categories: Array<{ id: string; name: string }>;
  locations: Array<{ id: string; name: string }>;
  onSubmit: (data: SaveProductRequest) => Promise<void>;
  onCancel: () => void;
  isSubmitting: boolean;
}

/** Stored unit codes (the DB value); labels come from i18n `products.form.units`. */
const UNIT_CODES = ["шт", "кг", "г", "л", "мл", "уп"] as const;

interface FormValues {
  name: string;
  unit: string;
  category_id: string;
  default_location_id: string;
  default_expiry_days: string;
  min_stock: string;
  active: boolean;
}

const FORM_FIELDS: ReadonlyArray<keyof FormValues> = [
  "name",
  "unit",
  "category_id",
  "default_location_id",
  "default_expiry_days",
  "min_stock",
  "active",
];

function isFormField(name: string): name is keyof FormValues {
  return (FORM_FIELDS as ReadonlyArray<string>).includes(name);
}

// Mirror SaveProductRequest's Assert\Range so the user sees the limit before the
// round trip; the server still enforces it. src/test/apiLimits.test.ts compares
// them with the spec.
export const EXPIRY_DAYS_MAX = 3650;
export const MIN_STOCK_MAX = 100_000;

export function ProductForm({
  product,
  initialBarcode,
  categories,
  locations,
  onSubmit,
  onCancel,
  isSubmitting,
}: ProductFormProps): ReactElement {
  const { t } = useTranslation();
  const [barcodesExpanded, setBarcodesExpanded] = useState(!!initialBarcode);
  const [barcodes, setBarcodes] = useState<string[]>(() => {
    if (initialBarcode) return [initialBarcode];
    return (product?.barcodes ?? []).map((b) => b.barcode);
  });
  const [newBarcode, setNewBarcode] = useState("");

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<FormValues>({
    defaultValues: {
      name: product?.name ?? "",
      unit: product?.unit ?? "шт",
      category_id: product?.category.id ?? categories[0]?.id ?? "",
      default_location_id:
        product?.default_location.id ?? locations[0]?.id ?? "",
      default_expiry_days: product?.default_expiry_days?.toString() ?? "",
      min_stock: product?.min_stock?.toString() ?? "0",
      active: product?.active ?? true,
    },
  });

  // The caller's mutation opts out of the global toast ({ handlesError: true }),
  // so this is the one reaction: a 422 lands on its fields (the backend reports
  // wire, snake_case, names, the same as FormValues), a taken name (409
  // PRODUCT_NAME_TAKEN) on the name field; anything it cannot place gets the
  // standard translated toast.
  const applyServerError = (error: unknown): void => {
    if (error instanceof ApiError && error.type === "PRODUCT_NAME_TAKEN") {
      setError("name", { type: "server", message: errorMessage(error) });
      return;
    }
    const fields =
      error instanceof ApiError && error.status === 422
        ? error.errors.filter((e) => isFormField(e.property))
        : [];
    for (const { property } of fields) {
      setError(property as keyof FormValues, {
        type: "server",
        message: t("errors.field_invalid"),
      });
    }
    if (fields.length === 0) reportError(error);
  };

  const handleAddBarcode = () => {
    const trimmed = newBarcode.trim();
    if (!trimmed) return;
    if (barcodes.includes(trimmed)) {
      toast.error(t("barcodes.duplicate"));
      return;
    }
    setBarcodes([...barcodes, trimmed]);
    setNewBarcode("");
  };

  const onFormSubmit = async (values: FormValues): Promise<void> => {
    const payload: SaveProductRequest = {
      name: values.name,
      unit: values.unit,
      category_id: values.category_id,
      default_location_id: values.default_location_id,
      default_expiry_days: values.default_expiry_days
        ? parseInt(values.default_expiry_days, 10)
        : undefined,
      min_stock: parseInt(values.min_stock, 10) || 0,
      active: values.active,
      // Always the full list: the backend reads a missing `barcodes` as "keep the
      // current ones", so omitting an empty list would make the last barcode
      // impossible to remove.
      barcodes,
    };
    try {
      await onSubmit(payload);
    } catch (error) {
      applyServerError(error);
    }
  };

  return (
    <form onSubmit={handleSubmit(onFormSubmit)} className="space-y-4">
      <div>
        <label
          htmlFor="product-name"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("products.form.name")}
        </label>
        <input
          id="product-name"
          type="text"
          placeholder={t("products.form.namePlaceholder")}
          {...register("name", { required: t("products.form.nameRequired") })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
        {errors.name && (
          <p className="mt-1 text-sm text-red-600">{errors.name.message}</p>
        )}
      </div>

      <div>
        <label
          htmlFor="product-unit"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("products.form.unit")}
        </label>
        <select
          id="product-unit"
          {...register("unit", { required: t("products.form.unitRequired") })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        >
          {UNIT_CODES.map((code) => (
            <option key={code} value={code}>
              {t(`products.form.units.${code}`)}
            </option>
          ))}
        </select>
        {errors.unit && (
          <p className="mt-1 text-sm text-red-600">{errors.unit.message}</p>
        )}
      </div>

      <div>
        <label
          htmlFor="product-category"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("products.form.category")}
        </label>
        <select
          id="product-category"
          {...register("category_id", {
            required: t("products.form.categoryRequired"),
          })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        >
          {categories.map((cat) => (
            <option key={cat.id} value={cat.id}>
              {cat.name}
            </option>
          ))}
        </select>
        {errors.category_id && (
          <p className="mt-1 text-sm text-red-600">
            {errors.category_id.message}
          </p>
        )}
      </div>

      <div>
        <label
          htmlFor="product-location"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("products.form.location")}
        </label>
        <select
          id="product-location"
          {...register("default_location_id", {
            required: t("products.form.locationRequired"),
          })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        >
          {locations.map((loc) => (
            <option key={loc.id} value={loc.id}>
              {loc.name}
            </option>
          ))}
        </select>
        {errors.default_location_id && (
          <p className="mt-1 text-sm text-red-600">
            {errors.default_location_id.message}
          </p>
        )}
      </div>

      <div className="grid grid-cols-2 gap-4">
        <div>
          <label
            htmlFor="product-expiry"
            className="block text-sm font-medium text-stone-700 mb-1"
          >
            {t("products.form.expiryDays")}
          </label>
          <input
            id="product-expiry"
            type="number"
            placeholder={t("products.form.optional")}
            {...register("default_expiry_days", {
              min: { value: 1, message: t("products.form.expiryMin") },
              max: {
                value: EXPIRY_DAYS_MAX,
                message: t("products.form.expiryMax", { max: EXPIRY_DAYS_MAX }),
              },
            })}
            className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
          {errors.default_expiry_days && (
            <p className="mt-1 text-sm text-red-600">
              {errors.default_expiry_days.message}
            </p>
          )}
        </div>
        <div>
          <label
            htmlFor="product-min-stock"
            className="block text-sm font-medium text-stone-700 mb-1"
          >
            {t("products.form.minStock")}
          </label>
          <input
            id="product-min-stock"
            type="number"
            {...register("min_stock", {
              min: { value: 0, message: t("products.form.minStockNegative") },
              max: {
                value: MIN_STOCK_MAX,
                message: t("products.form.minStockMax", { max: MIN_STOCK_MAX }),
              },
            })}
            className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
          {errors.min_stock && (
            <p className="mt-1 text-sm text-red-600">
              {errors.min_stock.message}
            </p>
          )}
        </div>
      </div>

      <div className="flex items-center gap-2">
        <input
          type="checkbox"
          id="active"
          {...register("active")}
          className="w-4 h-4 text-amber-500 border-stone-300 rounded focus:ring-amber-500"
        />
        <label htmlFor="active" className="text-sm font-medium text-stone-700">
          {t("products.form.active")}
        </label>
      </div>

      {/* Barcodes section */}
      <div className="border-t border-stone-200 pt-4">
        <button
          type="button"
          onClick={() => setBarcodesExpanded(!barcodesExpanded)}
          className="flex items-center gap-2 text-sm font-medium text-stone-700"
        >
          <span>{barcodesExpanded ? "\u25BC" : "\u25B6"}</span>
          {t("barcodes.title")} ({barcodes.length})
        </button>

        {barcodesExpanded && (
          <div className="mt-3 space-y-2">
            {barcodes.map((code) => (
              <div
                key={code}
                className="flex items-center justify-between bg-stone-50 px-3 py-2 rounded-lg"
              >
                <span className="font-mono text-sm">{code}</span>
                <button
                  type="button"
                  onClick={() =>
                    setBarcodes(barcodes.filter((b) => b !== code))
                  }
                  className="text-stone-400 hover:text-red-500"
                >
                  &times;
                </button>
              </div>
            ))}

            <div className="flex gap-2">
              <input
                type="text"
                value={newBarcode}
                onChange={(e) => setNewBarcode(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    handleAddBarcode();
                  }
                }}
                placeholder={t("barcodes.placeholder")}
                className="flex-1 px-3 py-2 border border-stone-300 rounded-lg text-sm"
              />
              <button
                type="button"
                onClick={handleAddBarcode}
                className="px-4 py-2 bg-stone-100 rounded-lg hover:bg-stone-200 text-sm"
              >
                {t("barcodes.add")}
              </button>
            </div>
          </div>
        )}
      </div>

      <FormActions
        onCancel={onCancel}
        isSubmitting={isSubmitting}
        submitLabel={
          product ? t("products.form.save") : t("products.form.create")
        }
        submittingLabel={t("products.form.saving")}
      />
    </form>
  );
}
