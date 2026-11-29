import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { describe, expect, it } from "vitest";
import {
  ProductUnit,
  ScheduleType,
  TaskPriority,
} from "@/api/generated/models";
import {
  EXPIRY_DAYS_MAX,
  MIN_STOCK_MAX,
} from "@/features/products/ProductForm";
import { ADD_STOCK_QUANTITY_MAX } from "@/features/stock/components/AddStockModal";
import { SCHEDULE_VALUE_MAX } from "@/features/tasks/components/ChoreForm";

// The forms repeat the backend's limits so the user sees them before submitting.
// The committed spec is generated from the backend DTOs, so comparing against it
// catches drift. Read it from disk here only: app code must not import it (the
// frontend Docker build context contains frontend/ alone).
interface Property {
  maximum?: number;
  enum?: string[];
  "x-maximum-by-schedule-type"?: Record<string, number>;
}
const spec = JSON.parse(
  readFileSync(resolve(__dirname, "../../../backend/openapi.json"), "utf8"),
) as {
  components: {
    schemas: Record<string, { properties: Record<string, Property> }>;
  };
};

function property(schema: string, name: string): Property {
  const found = spec.components.schemas[schema]?.properties[name];
  if (!found)
    throw new Error(`${schema}.${name} is not in backend/openapi.json`);
  return found;
}

describe("form limits match the backend spec", () => {
  it("product form", () => {
    expect(EXPIRY_DAYS_MAX).toBe(
      property("SaveProductRequest", "default_expiry_days").maximum,
    );
    expect(MIN_STOCK_MAX).toBe(
      property("SaveProductRequest", "min_stock").maximum,
    );
  });

  it("add-stock quantity", () => {
    expect(ADD_STOCK_QUANTITY_MAX).toBe(
      property("AddStockRequest", "quantity").maximum,
    );
  });

  it("chore schedule value per type", () => {
    expect(SCHEDULE_VALUE_MAX).toEqual(
      property("SaveChoreRequest", "schedule_value")[
        "x-maximum-by-schedule-type"
      ],
    );
  });

  // The option lists come from the generated response enums; the request DTOs
  // validate against their own Choice lists, which must be the same set.
  it("chore, task and product unit option lists", () => {
    expect(Object.values(ScheduleType)).toEqual(
      property("SaveChoreRequest", "schedule_type").enum,
    );
    expect(Object.values(TaskPriority)).toEqual(
      property("SaveTaskRequest", "priority").enum,
    );
    expect(Object.values(ProductUnit)).toEqual(
      property("SaveProductRequest", "unit").enum,
    );
  });
});
