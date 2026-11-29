import type { ReactElement } from "react";
import { useForm } from "react-hook-form";
import { describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@/test/utils";
import { Checkbox, Input, SearchInput, Select } from "./controls";
import { Field } from "./Field";

describe("compact controls", () => {
  it("renders Input and Select at the compact size", () => {
    render(
      <>
        <Input size="sm" aria-label="Rename" />
        <Select size="sm" aria-label="Unit">
          <option value="pc">pc</option>
        </Select>
        <Input aria-label="Default" />
      </>,
    );
    expect(screen.getByLabelText("Rename")).toHaveClass("px-2", "py-1");
    expect(screen.getByLabelText("Unit")).toHaveClass("px-2", "py-1");
    expect(screen.getByLabelText("Default")).toHaveClass("px-4", "py-2");
  });

  it("keeps the Field wiring at the compact size", () => {
    render(
      <Field label="Qty" error="Too big">
        <Input size="sm" />
      </Field>,
    );
    expect(screen.getByLabelText("Qty")).toHaveAccessibleDescription("Too big");
  });
});

describe("SearchInput", () => {
  it("is a text box that passes native props through", async () => {
    const onChange = vi.fn();
    const { user } = render(
      <SearchInput placeholder="Search" onChange={onChange} />,
    );
    const box = screen.getByPlaceholderText("Search");
    expect(box).toHaveAttribute("type", "text");
    await user.type(box, "a");
    expect(onChange).toHaveBeenCalled();
  });

  it("puts layout classes on the wrapper, not the input", () => {
    render(<SearchInput placeholder="Search" className="flex-1" />);
    const box = screen.getByPlaceholderText("Search");
    expect(box).not.toHaveClass("flex-1");
    expect(box.parentElement).toHaveClass("relative", "flex-1");
  });
});

function CheckboxForm({
  onValid,
}: {
  onValid: (values: { active: boolean }) => void;
}): ReactElement {
  const { register, handleSubmit } = useForm<{ active: boolean }>({
    defaultValues: { active: true },
  });
  return (
    <form onSubmit={handleSubmit(onValid)}>
      <Checkbox label="Active" {...register("active")} />
      <button type="submit">Save</button>
    </form>
  );
}

describe("Checkbox", () => {
  it("is labelled by its text and toggles through the label", async () => {
    const { user } = render(<Checkbox label="Optional" />);
    const box = screen.getByRole("checkbox", { name: "Optional" });
    expect(box).not.toBeChecked();
    await user.click(screen.getByText("Optional"));
    expect(box).toBeChecked();
  });

  it("uses the given id and passes native props through", () => {
    render(<Checkbox id="active" label="Active" disabled defaultChecked />);
    const box = screen.getByLabelText("Active");
    expect(box).toHaveAttribute("id", "active");
    expect(box).toBeDisabled();
    expect(box).toBeChecked();
  });

  it("works with react-hook-form register", async () => {
    const onValid = vi.fn();
    const { user } = render(<CheckboxForm onValid={onValid} />);
    const box = screen.getByRole("checkbox", { name: "Active" });
    expect(box).toBeChecked();
    await user.click(box);
    await user.click(screen.getByRole("button", { name: "Save" }));
    await waitFor(() => {
      expect(onValid).toHaveBeenCalledWith(
        { active: false },
        expect.anything(),
      );
    });
  });
});
