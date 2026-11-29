import { describe, expect, it, vi } from "vitest";
import {
  createCategory,
  createLocation,
  createProductResponse,
} from "@/test/mocks/data";
import { render, screen, waitFor } from "@/test/utils";
import { ApiError } from "../../api/client";
import { ProductUnit } from "../../api/generated/models";
import { ProductForm } from "./ProductForm";

describe("ProductForm", () => {
  const categories = [
    createCategory({ id: "cat-1", name: "Молочные" }),
    createCategory({ id: "cat-2", name: "Мясо" }),
  ];

  const locations = [
    createLocation({ id: "loc-1", name: "Холодильник" }),
    createLocation({ id: "loc-2", name: "Кладовка" }),
  ];

  const defaultProps = {
    categories,
    locations,
    onSubmit: vi.fn(),
    onCancel: vi.fn(),
    isSubmitting: false,
  };

  it("renders all form fields", () => {
    render(<ProductForm {...defaultProps} />);

    expect(screen.getByLabelText(/Название/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Единица измерения/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Категория/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Место хранения/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Срок годности/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Мин. запас/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/Активен/i)).toBeInTheDocument();
  });

  it("offers every backend unit as its code, labelled in the UI language", () => {
    render(<ProductForm {...defaultProps} />);

    const options = screen.getAllByRole<HTMLOptionElement>("option", {
      name: /\(/,
    });
    expect(options.map((o) => o.value)).toEqual(Object.values(ProductUnit));
    expect(options.map((o) => o.textContent)).toEqual([
      "шт (штуки)",
      "кг (килограммы)",
      "г (граммы)",
      "л (литры)",
      "мл (миллилитры)",
      "уп (упаковки)",
    ]);
    expect(screen.getByLabelText(/Единица измерения/i)).toHaveValue("piece");
  });

  it("selects the product's stored unit and submits the chosen code", async () => {
    const onSubmit = vi.fn();
    const product = createProductResponse({
      unit: "ml",
      category: { id: "cat-1" },
      default_location: { id: "loc-1" },
    });
    const { user } = render(
      <ProductForm {...defaultProps} product={product} onSubmit={onSubmit} />,
    );
    const unit = screen.getByLabelText(/Единица измерения/i);
    expect(unit).toHaveValue("ml");

    await user.selectOptions(unit, "кг (килограммы)");
    await user.click(screen.getByRole("button", { name: /Сохранить/i }));

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledWith(
        expect.objectContaining({ unit: "kg" }),
      );
    });
  });

  it("validates required name field", async () => {
    const onSubmit = vi.fn();

    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );

    // Submit without filling name
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    await waitFor(() => {
      expect(screen.getByText(/обязательно/i)).toBeInTheDocument();
    });
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it("toggles barcode section visibility", async () => {
    const { user } = render(<ProductForm {...defaultProps} />);

    // Barcode section should be collapsed by default
    expect(screen.queryByPlaceholderText(/штрихкод/i)).not.toBeInTheDocument();

    // Click to expand
    await user.click(screen.getByText(/Штрихкоды/i));

    // Now barcode input should be visible
    expect(screen.getByPlaceholderText(/штрихкод/i)).toBeInTheDocument();
  });

  it("adds barcode to list", async () => {
    const { user } = render(<ProductForm {...defaultProps} />);

    // Expand barcode section
    await user.click(screen.getByText(/Штрихкоды/i));

    // Add barcode
    await user.type(screen.getByPlaceholderText(/штрихкод/i), "1234567890");
    await user.click(screen.getByRole("button", { name: /Добавить/i }));

    // Barcode should appear in list
    expect(screen.getByText("1234567890")).toBeInTheDocument();
  });

  it("removes barcode from list", async () => {
    const { user } = render(
      <ProductForm {...defaultProps} initialBarcode="1234567890" />,
    );

    // Barcode should be visible (section auto-expanded when initialBarcode provided)
    expect(screen.getByText("1234567890")).toBeInTheDocument();

    // Remove barcode
    await user.click(screen.getByRole("button", { name: "×" }));

    // Barcode should be gone
    expect(screen.queryByText("1234567890")).not.toBeInTheDocument();
  });

  it("sends an empty barcode list when the last barcode is removed", async () => {
    const onSubmit = vi.fn();

    const { user } = render(
      <ProductForm
        {...defaultProps}
        onSubmit={onSubmit}
        initialBarcode="1234567890"
      />,
    );

    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.click(screen.getByRole("button", { name: "×" }));
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledWith(
        expect.objectContaining({ barcodes: [] }),
      );
    });
  });

  it("submits form with all data", async () => {
    const onSubmit = vi.fn();

    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );

    // Fill form
    await user.type(screen.getByLabelText(/Название/i), "Молоко 3.2%");

    // Submit
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledWith(
        expect.objectContaining({
          name: "Молоко 3.2%",
          category_id: "cat-1",
          default_location_id: "loc-1",
        }),
      );
    });
  });

  it("maps a 422 onto the offending field using the wire name, without a toast", async () => {
    const onSubmit = vi.fn().mockRejectedValue(
      new ApiError(422, {
        type: "VALIDATION_ERROR",
        errors: [{ property: "min_stock", violation: "Too many" }],
      }),
    );
    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );
    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    // Translated, not the backend's English violation text.
    expect(
      await screen.findByText("Недопустимое значение"),
    ).toBeInTheDocument();
    expect(screen.queryByText("Too many")).not.toBeInTheDocument();
    expect(
      screen.queryByText("Проверьте введённые данные."),
    ).not.toBeInTheDocument();
  });

  it("toasts a 422 it cannot place on a field", async () => {
    const onSubmit = vi.fn().mockRejectedValue(
      new ApiError(422, {
        type: "VALIDATION_ERROR",
        errors: [{ property: "something_else", violation: "Nope" }],
      }),
    );
    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );
    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    expect(
      await screen.findByText("Проверьте введённые данные."),
    ).toBeInTheDocument();
  });

  it("shows a taken name (409) on the name field, without a toast", async () => {
    const onSubmit = vi
      .fn()
      .mockRejectedValue(
        new ApiError(409, { type: "PRODUCT_NAME_TAKEN", name: "Молоко" }),
      );
    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );
    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    const message = await screen.findByText("Товар «Молоко» уже существует");
    // Rendered once: under the name input, not also as a toast.
    expect(screen.getAllByText("Товар «Молоко» уже существует")).toHaveLength(
      1,
    );
    expect(message.previousElementSibling).toBe(
      screen.getByLabelText(/Название/i),
    );
  });

  it("toasts the owning product on a barcode conflict", async () => {
    const onSubmit = vi.fn().mockRejectedValue(
      new ApiError(409, {
        type: "BARCODE_ALREADY_EXISTS",
        barcode: "4600000000001",
        product_name: "Кефир",
      }),
    );
    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );
    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    expect(await screen.findByText(/Кефир/)).toBeInTheDocument();
  });

  it("rejects an expiry beyond the backend limit before submitting", async () => {
    const onSubmit = vi.fn();
    const { user } = render(
      <ProductForm {...defaultProps} onSubmit={onSubmit} />,
    );
    await user.type(screen.getByLabelText(/Название/i), "Молоко");
    await user.type(screen.getByLabelText(/Срок годности/i), "4000");
    await user.click(screen.getByRole("button", { name: /Создать/i }));

    expect(await screen.findByText("Не больше 3650")).toBeInTheDocument();
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it("shows 'Сохранить' button when editing", () => {
    const product = createProductResponse({
      name: "Молоко",
      category: { id: "cat-1", name: "Молочные" },
      default_location: { id: "loc-1", name: "Холодильник" },
    });

    render(<ProductForm {...defaultProps} product={product} />);

    expect(
      screen.getByRole("button", { name: /Сохранить/i }),
    ).toBeInTheDocument();
  });

  it("calls onCancel when cancel clicked", async () => {
    const onCancel = vi.fn();

    const { user } = render(
      <ProductForm {...defaultProps} onCancel={onCancel} />,
    );

    await user.click(screen.getByRole("button", { name: /Отмена/i }));

    expect(onCancel).toHaveBeenCalled();
  });
});
