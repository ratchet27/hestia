import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@/test/utils";
import { Button } from "./Button";

describe("Button", () => {
  it("does not submit the surrounding form by default", async () => {
    const onSubmit = vi.fn((e: { preventDefault: () => void }) =>
      e.preventDefault(),
    );
    const { user } = render(
      <form onSubmit={onSubmit}>
        <Button>Cancel</Button>
      </form>,
    );

    const button = screen.getByRole("button", { name: "Cancel" });
    expect(button).toHaveAttribute("type", "button");
    await user.click(button);
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it("submits when given type=submit", async () => {
    const onSubmit = vi.fn((e: { preventDefault: () => void }) =>
      e.preventDefault(),
    );
    const { user } = render(
      <form onSubmit={onSubmit}>
        <Button type="submit">Save</Button>
      </form>,
    );

    await user.click(screen.getByRole("button", { name: "Save" }));
    expect(onSubmit).toHaveBeenCalledTimes(1);
  });

  it("passes native props through and blocks clicks when disabled", async () => {
    const onClick = vi.fn();
    const { user } = render(
      <Button variant="danger" disabled aria-label="Delete" onClick={onClick}>
        x
      </Button>,
    );

    const button = screen.getByRole("button", { name: "Delete" });
    expect(button).toBeDisabled();
    await user.click(button);
    expect(onClick).not.toHaveBeenCalled();
  });

  it("appends layout classes to the variant classes", () => {
    render(
      <Button variant="secondary" className="flex-1">
        Cancel
      </Button>,
    );
    expect(screen.getByRole("button", { name: "Cancel" })).toHaveClass(
      "border-line",
      "flex-1",
    );
  });

  it("renders ghost without a box so it suits an icon-only remove button", () => {
    render(
      <Button variant="ghost" size="sm" aria-label="Remove">
        &times;
      </Button>,
    );
    const button = screen.getByRole("button", { name: "Remove" });
    expect(button).toHaveClass("text-ink-muted", "hover:text-danger");
    expect(button).not.toHaveClass("px-3", "rounded-lg");
  });
});
