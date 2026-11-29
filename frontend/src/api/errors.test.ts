import { describe, expect, it } from "vitest";
import { ApiError } from "./client";
import { errorMessage } from "./errors";

describe("errorMessage", () => {
  it("translates the problem type, interpolating its extra fields", () => {
    const error = new ApiError(409, {
      title: "Insufficient stock",
      type: "INSUFFICIENT_STOCK",
      code: 409,
      detail: "Cannot consume 3 units, only 1 available at this location",
      requested: 3,
      available: 1,
    });

    expect(errorMessage(error)).toBe(
      "Недостаточно запаса: доступно 1, нужно 3",
    );
  });

  it("falls back to the generic message for an unknown type, never the backend's English", () => {
    const error = new ApiError(418, {
      title: "I'm a teapot",
      type: "TEAPOT",
      detail: "Short and stout",
    });

    expect(errorMessage(error)).toBe(
      "Что-то пошло не так. Попробуйте ещё раз.",
    );
  });

  it("falls back to the generic message for a non-API failure", () => {
    expect(errorMessage(new TypeError("Failed to fetch"))).toBe(
      "Что-то пошло не так. Попробуйте ещё раз.",
    );
  });
});
