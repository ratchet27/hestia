import type { ReactElement } from "react";
import { useForm } from "react-hook-form";
import { describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@/test/utils";
import { Input, Select, Textarea } from "./controls";
import { Field } from "./Field";

describe("Field", () => {
  it("labels the control it wraps", () => {
    render(
      <Field label="Name">
        <Input />
      </Field>,
    );
    expect(screen.getByRole("textbox", { name: "Name" })).toBeInTheDocument();
  });

  it("uses the given id for the control", () => {
    render(
      <Field id="task-name" label="Name">
        <Input />
      </Field>,
    );
    expect(screen.getByLabelText("Name")).toHaveAttribute("id", "task-name");
  });

  it("leaves a valid control without error wiring", () => {
    render(
      <Field label="Name">
        <Input />
      </Field>,
    );
    const input = screen.getByLabelText("Name");
    expect(input).not.toHaveAttribute("aria-invalid");
    expect(input).not.toHaveAttribute("aria-describedby");
  });

  it("marks the control invalid and describes it by the error", () => {
    render(
      <Field label="Name" error="Name is required">
        <Input />
      </Field>,
    );
    const input = screen.getByLabelText("Name");
    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input).toHaveAccessibleDescription("Name is required");
  });

  it("describes the control by hint and error together", () => {
    render(
      <Field label="Days" hint="1 to 365" error="Too large">
        <Input type="number" />
      </Field>,
    );
    expect(screen.getByLabelText("Days")).toHaveAccessibleDescription(
      "1 to 365 Too large",
    );
  });

  it("keeps a describedby the control sets itself", () => {
    render(
      <>
        <p id="extra">Extra</p>
        <Field label="Name" error="Required">
          <Input aria-describedby="extra" />
        </Field>
      </>,
    );
    expect(screen.getByLabelText("Name")).toHaveAccessibleDescription(
      "Required Extra",
    );
  });

  it("wires Select and Textarea the same way", () => {
    render(
      <>
        <Field label="Priority" error="Pick one">
          <Select>
            <option value="low">Low</option>
          </Select>
        </Field>
        <Field label="Instructions">
          <Textarea />
        </Field>
      </>,
    );
    expect(screen.getByRole("combobox", { name: "Priority" })).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    expect(
      screen.getByRole("textbox", { name: "Instructions" }),
    ).toBeInTheDocument();
  });

  it("passes native props through", () => {
    render(
      <Field label="Amount">
        <Input type="number" min="1" disabled placeholder="1" />
      </Field>,
    );
    const input = screen.getByRole("spinbutton", { name: "Amount" });
    expect(input).toHaveAttribute("min", "1");
    expect(input).toBeDisabled();
    expect(input).toHaveAttribute("placeholder", "1");
  });
});

interface Values {
  name: string;
  priority: string;
  notes: string;
}

function RegisteredForm({
  onValid,
}: {
  onValid: (values: Values) => void;
}): ReactElement {
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<Values>({
    defaultValues: { name: "", priority: "medium", notes: "" },
  });
  return (
    <form onSubmit={handleSubmit(onValid)}>
      <Field label="Name" error={errors.name?.message}>
        <Input {...register("name", { required: "Name is required" })} />
      </Field>
      <Field label="Priority">
        <Select {...register("priority")}>
          <option value="medium">Medium</option>
          <option value="high">High</option>
        </Select>
      </Field>
      <Field label="Notes">
        <Textarea {...register("notes")} />
      </Field>
      <button type="submit">Save</button>
    </form>
  );
}

describe("controls with react-hook-form", () => {
  it("shows the validation error wired to the control and focuses it", async () => {
    const onValid = vi.fn();
    const { user } = render(<RegisteredForm onValid={onValid} />);

    await user.click(screen.getByRole("button", { name: "Save" }));

    const name = screen.getByLabelText("Name");
    expect(name).toHaveAttribute("aria-invalid", "true");
    expect(name).toHaveAccessibleDescription("Name is required");
    // RHF focuses the first invalid field through the registered ref.
    expect(name).toHaveFocus();
    expect(onValid).not.toHaveBeenCalled();
  });

  it("submits values typed into registered controls", async () => {
    const onValid = vi.fn();
    const { user } = render(<RegisteredForm onValid={onValid} />);

    await user.type(screen.getByLabelText("Name"), "Milk");
    await user.selectOptions(screen.getByLabelText("Priority"), "high");
    await user.type(screen.getByLabelText("Notes"), "2%");
    await user.click(screen.getByRole("button", { name: "Save" }));

    await waitFor(() => {
      expect(onValid).toHaveBeenCalledWith(
        { name: "Milk", priority: "high", notes: "2%" },
        expect.anything(),
      );
    });
  });
});
