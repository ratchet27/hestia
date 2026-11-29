import type { TFunction } from "i18next";
import type { ProductUnit } from "../api/generated/models";

// The short form of each unit ("шт", "pcs"). A Record so a unit added to the
// backend enum fails tsc here until it has a translation key.
const UNIT_KEYS: Record<ProductUnit, string> = {
  piece: "units.piece",
  kg: "units.kg",
  g: "units.g",
  l: "units.l",
  ml: "units.ml",
  pack: "units.pack",
};

/**
 * The one way to show a unit: its translated short form, preceded by the quantity
 * when there is one ("шт" / "1 шт", "pcs" / "1 pc"). Never print the raw code.
 */
export function formatUnit(
  t: TFunction,
  unit: ProductUnit,
  quantity?: number,
): string {
  if (quantity === undefined) return t(UNIT_KEYS[unit]);
  return `${quantity} ${t(UNIT_KEYS[unit], { count: quantity })}`;
}

// One stock entry is exactly one unit of a product: `addStock` creates N
// entries for quantity N and `consumeStock` deletes entries one by one. The UI
// therefore never reads a quantity field off an entry; it is always 1.
export function entryQuantity(t: TFunction, unit: ProductUnit): string {
  return formatUnit(t, unit, 1);
}
