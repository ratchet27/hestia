import type {
  RecipeIngredientPayload,
  RecipeIngredientResponse,
} from "../../api/generated/models";

export function toIngredientPayloads(
  ingredients: RecipeIngredientResponse[],
): RecipeIngredientPayload[] {
  return ingredients.map((i) => ({
    product_id: i.product_id,
    required_count: i.required_count ?? 1,
    consume_on_cook: i.consume_on_cook ?? true,
  }));
}
