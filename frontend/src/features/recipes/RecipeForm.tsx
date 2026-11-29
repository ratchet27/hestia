import { type ReactElement, useEffect } from "react";
import { useFieldArray, useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { ApiError } from "../../api/client";
import { reportError } from "../../api/errors";
import type { SaveRecipeRequest } from "../../api/generated/models";
import { useProducts } from "../../api/queries/products";
import {
  useCreateRecipe,
  useRecipes,
  useUpdateRecipe,
} from "../../api/queries/recipes";
import { Modal } from "../../components/Modal";
import { Button } from "../../components/ui/Button";
import {
  Checkbox,
  Input,
  Select,
  Textarea,
} from "../../components/ui/controls";
import { Field } from "../../components/ui/Field";
import { toIngredientPayloads } from "./ingredients";

interface IngredientRow {
  product_id: string;
  required_count: number;
  consume_on_cook: boolean;
}

interface RecipeFormValues {
  name: string;
  instructions: string;
  source_url: string;
  ingredients: IngredientRow[];
}

export function RecipeForm({
  recipeId,
  onClose,
}: {
  recipeId: string | null;
  onClose: () => void;
}): ReactElement {
  const { t } = useTranslation();
  const { data: products = [] } = useProducts();
  const { data: recipes = [] } = useRecipes();
  // applyServerError below is the one reaction to these mutations' errors.
  const create = useCreateRecipe({ handlesError: true });
  const update = useUpdateRecipe({ handlesError: true });

  const existing = recipeId
    ? recipes.find((r) => r.id === recipeId)
    : undefined;

  const { register, control, handleSubmit, setError, reset, formState } =
    useForm<RecipeFormValues>({
      defaultValues: {
        name: existing?.name ?? "",
        instructions: existing?.instructions ?? "",
        source_url: existing?.source_url ?? "",
        ingredients: toIngredientPayloads(existing?.ingredients ?? []),
      },
    });

  // When editing, the recipes query resolves asynchronously after mount.
  // Re-populate the form once the existing record becomes available.
  useEffect(() => {
    if (existing) {
      reset({
        name: existing.name ?? "",
        instructions: existing.instructions ?? "",
        source_url: existing.source_url ?? "",
        ingredients: toIngredientPayloads(existing.ingredients),
      });
    }
  }, [existing, reset]);

  // Highlight the offending fields on a 422; anything that lands on no field
  // gets the standard translated toast. Runs from the submit path, not an
  // effect, so it cannot replay when the modal re-opens.
  const applyServerError = (error: unknown): void => {
    let mapped = false;
    if (error instanceof ApiError && error.status === 422) {
      for (const violation of error.errors) {
        // Symfony paths like "ingredients[0].product_id" -> RHF "ingredients.0.product_id".
        const path = violation.property.replace(/\[(\d+)\]/g, ".$1");
        if (
          path === "name" ||
          path === "source_url" ||
          path === "instructions" ||
          path.startsWith("ingredients")
        ) {
          setError(path as Parameters<typeof setError>[0], {
            type: "server",
            message: t("errors.field_invalid"),
          });
          mapped = true;
        }
      }
    }
    if (!mapped) reportError(error);
  };

  const { fields, append, remove } = useFieldArray({
    control,
    name: "ingredients",
  });

  const onSubmit = handleSubmit(async (values) => {
    if (values.ingredients.length === 0) {
      setError("ingredients", {
        type: "manual",
        message: t("recipes.ingredientsRequired"),
      });
      return;
    }
    const payload: SaveRecipeRequest = {
      name: values.name,
      instructions: values.instructions || null,
      source_url: values.source_url || null,
      ingredients: values.ingredients.map((i) => ({
        product_id: i.product_id,
        required_count: Number(i.required_count),
        consume_on_cook: i.consume_on_cook,
      })),
    };
    try {
      if (recipeId) {
        await update.mutateAsync({ id: recipeId, data: payload });
      } else {
        await create.mutateAsync(payload);
      }
      onClose();
    } catch (error) {
      // Keep the form open so the user can correct and retry.
      applyServerError(error);
    }
  });

  return (
    <Modal
      title={recipeId ? t("recipes.editRecipe") : t("recipes.newRecipe")}
      onClose={onClose}
      size="lg"
    >
      <form onSubmit={onSubmit} className="space-y-4">
        <Field
          id="recipe-name"
          label={t("recipes.name")}
          error={formState.errors.name ? t("recipes.nameRequired") : undefined}
        >
          <Input {...register("name", { required: true })} />
        </Field>

        <div>
          <span className="block text-sm font-medium text-ink-soft mb-1">
            {t("recipes.ingredients")}
          </span>
          <div className="space-y-2">
            {fields.map((field, index) => (
              <div key={field.id} className="flex items-center gap-2">
                <Select
                  size="sm"
                  {...register(`ingredients.${index}.product_id`, {
                    required: true,
                  })}
                  className="flex-1"
                >
                  <option value="">—</option>
                  {products.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name}
                    </option>
                  ))}
                </Select>
                <Input
                  size="sm"
                  type="number"
                  min={1}
                  {...register(`ingredients.${index}.required_count`, {
                    valueAsNumber: true,
                    min: 1,
                  })}
                  className="w-16"
                />
                <Checkbox
                  label={t("recipes.consumeOnCook")}
                  {...register(`ingredients.${index}.consume_on_cook`)}
                />
                <Button variant="ghost" onClick={() => remove(index)}>
                  ✕
                </Button>
              </div>
            ))}
          </div>
          <Button
            variant="link"
            onClick={() =>
              append({
                product_id: "",
                required_count: 1,
                consume_on_cook: true,
              })
            }
            className="mt-2"
          >
            {t("recipes.addIngredient")}
          </Button>
          {formState.errors.ingredients?.message && (
            <p className="mt-1 text-sm text-danger-strong">
              {formState.errors.ingredients.message}
            </p>
          )}
        </div>

        <Field id="recipe-instructions" label={t("recipes.instructions")}>
          <Textarea {...register("instructions")} rows={3} />
        </Field>

        <Field
          id="recipe-source"
          label={t("recipes.sourceUrl")}
          error={formState.errors.source_url?.message}
        >
          <Input
            {...register("source_url", {
              validate: (value) =>
                !value ||
                /^https?:\/\/.+/.test(value) ||
                t("recipes.invalidUrl"),
            })}
          />
        </Field>

        <div className="flex justify-end gap-2 pt-2">
          <Button variant="secondary" onClick={onClose}>
            {t("common.cancel")}
          </Button>
          <Button
            variant="dark"
            type="submit"
            disabled={create.isPending || update.isPending}
          >
            {t("common.save")}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
