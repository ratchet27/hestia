import { type ReactElement, useState } from "react";
import { useTranslation } from "react-i18next";
import {
  useAddMissingToShoppingList,
  useCookRecipe,
  useRecipes,
} from "../../api/queries/recipes";
import { Icons } from "../../components/Icons";
import { PageHeader } from "../../components/PageHeader";
import { Button } from "../../components/ui/Button";
import { Card } from "../../components/ui/Card";
import { RecipeForm } from "./RecipeForm";

export function RecipesPage(): ReactElement {
  const { t } = useTranslation();
  const { data: recipes = [], isLoading } = useRecipes();
  const cook = useCookRecipe();
  const addMissing = useAddMissingToShoppingList();
  const [editingId, setEditingId] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);

  return (
    <div className="p-8">
      <PageHeader
        title={t("recipes.title")}
        subtitle={t("recipes.subtitle")}
        actions={
          <Button variant="dark" onClick={() => setCreating(true)}>
            <Icons.Plus />
            {t("recipes.newRecipe")}
          </Button>
        }
      />

      {isLoading && <p className="text-stone-500">{t("common.loading")}</p>}

      <div className="grid grid-cols-2 gap-6">
        {recipes.map((recipe) => {
          const missingCount = recipe.ingredients.filter(
            (i) => !i.has_enough,
          ).length;

          return (
            <Card key={recipe.id} className="overflow-hidden">
              <div className="p-4 border-b border-stone-100 flex justify-between items-center">
                <h3 className="font-semibold text-stone-800 text-lg">
                  {recipe.name}
                </h3>
                {recipe.cookable ? (
                  <span className="px-3 py-1 bg-green-100 text-green-700 rounded-full text-sm font-medium">
                    {t("recipes.canCook")}
                  </span>
                ) : (
                  <span className="px-3 py-1 bg-red-100 text-red-700 rounded-full text-sm font-medium">
                    {t("recipes.missingIngredients", { count: missingCount })}
                  </span>
                )}
              </div>
              <div className="p-4">
                <h4 className="text-sm font-medium text-stone-600 mb-3">
                  {t("recipes.ingredients")}
                </h4>
                <div className="space-y-2">
                  {recipe.ingredients.map((ing) => (
                    <div
                      key={ing.id}
                      className="flex items-center justify-between"
                    >
                      <span
                        className={
                          ing.has_enough ? "text-stone-800" : "text-red-600"
                        }
                      >
                        {ing.product_name}
                        {ing.consume_on_cook ? "" : ` ${t("recipes.staple")}`}
                      </span>
                      <span
                        className={`text-sm ${ing.has_enough ? "text-green-600" : "text-red-600"}`}
                      >
                        {ing.in_stock} / {ing.required_count}
                        {ing.has_enough ? " ✓" : " ✗"}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
              <div className="p-4 bg-stone-50 border-t border-stone-100 flex gap-2">
                <Button
                  disabled={
                    !recipe.cookable ||
                    (cook.isPending && cook.variables === recipe.id)
                  }
                  onClick={() => cook.mutate(recipe.id)}
                  className="flex-1"
                >
                  {t("recipes.cook")}
                </Button>
                {!recipe.cookable && (
                  <Button
                    variant="secondary"
                    disabled={
                      addMissing.isPending && addMissing.variables === recipe.id
                    }
                    onClick={() => addMissing.mutate(recipe.id)}
                  >
                    {t("recipes.addToShoppingList")}
                  </Button>
                )}
                <Button
                  variant="secondary"
                  onClick={() => setEditingId(recipe.id)}
                >
                  {t("common.edit")}
                </Button>
              </div>
            </Card>
          );
        })}
      </div>

      {(creating || editingId) && (
        <RecipeForm
          recipeId={editingId}
          onClose={() => {
            setCreating(false);
            setEditingId(null);
          }}
        />
      )}
    </div>
  );
}
