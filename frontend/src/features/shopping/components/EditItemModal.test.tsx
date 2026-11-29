import { describe, expect, it, vi } from "vitest";
import type { ShoppingItemResponse } from "@/api/generated/models";
import { render, screen } from "@/test/utils";
import { EditItemModal } from "./EditItemModal";

const item = {
  id: "item-1",
  name: "Молоко",
  amount: 2,
  note: "2.5%",
} as ShoppingItemResponse;

describe("EditItemModal", () => {
  it("prefills the item's amount and note", () => {
    render(<EditItemModal item={item} onClose={vi.fn()} onSave={vi.fn()} />);

    expect(screen.getByRole("dialog", { name: "Молоко" })).toBeInTheDocument();
    expect(screen.getByLabelText("Количество")).toHaveValue(2);
    expect(screen.getByLabelText("Заметка")).toHaveValue("2.5%");
  });

  it("saves the edited values", async () => {
    const onSave = vi.fn();
    const { user } = render(
      <EditItemModal item={item} onClose={vi.fn()} onSave={onSave} />,
    );

    const amount = screen.getByLabelText("Количество");
    await user.clear(amount);
    await user.type(amount, "5");
    const note = screen.getByLabelText("Заметка");
    await user.clear(note);
    await user.type(note, "обезжиренное");
    await user.click(screen.getByRole("button", { name: "Сохранить" }));

    expect(onSave).toHaveBeenCalledWith("item-1", 5, "обезжиренное");
  });

  it("disables saving while the amount is below 1", async () => {
    const { user } = render(
      <EditItemModal item={item} onClose={vi.fn()} onSave={vi.fn()} />,
    );

    await user.clear(screen.getByLabelText("Количество"));
    expect(screen.getByRole("button", { name: "Сохранить" })).toBeDisabled();
  });
});
