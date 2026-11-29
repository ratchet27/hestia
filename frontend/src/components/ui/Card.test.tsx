import { describe, expect, it } from "vitest";
import { render, screen } from "@/test/utils";
import { Card } from "./Card";

describe("Card", () => {
  it("renders its children with layout classes and native props", () => {
    render(
      <Card className="p-6" aria-label="Summary">
        <p>Content</p>
      </Card>,
    );
    // A plain div is not a landmark, so find it through its child.
    const card = screen.getByText("Content").parentElement;
    expect(card).toHaveAttribute("aria-label", "Summary");
    expect(card).toHaveClass("bg-surface", "border-line-subtle", "p-6");
  });
});
