import { type ReactElement, useMemo, useState } from "react";
import toast from "react-hot-toast";
import { useTranslation } from "react-i18next";
import { useSearchParams } from "react-router-dom";
import type {
  ProductResponse,
  SaveProductRequest,
} from "../../api/generated/models";
import {
  useCategories,
  useCreateProduct,
  useLocations,
  useProducts,
  useUpdateProduct,
} from "../../api/queries";
import { Icons } from "../../components/Icons";
import { Modal } from "../../components/Modal";
import { PageHeader } from "../../components/PageHeader";
import { ProductsGridSkeleton } from "../../components/ProductSkeleton";
import { Button } from "../../components/ui/Button";
import { SearchInput, Select } from "../../components/ui/controls";
import { ProductForm } from "./ProductForm";
import { getCategoryColor } from "./utils/categoryColors";

function firstBarcode(product: ProductResponse): string | undefined {
  return product.barcodes?.[0]?.barcode;
}

export function ProductsPage(): ReactElement {
  const { t } = useTranslation();
  const [searchTerm, setSearchTerm] = useState("");
  // The category filter lives in the URL so a reload or a shared link keeps it.
  const [searchParams, setSearchParams] = useSearchParams();
  const categoryFilter = searchParams.get("category") ?? "all";
  const setCategoryFilter = (id: string) =>
    setSearchParams(id === "all" ? {} : { category: id }, { replace: true });
  const [showAddModal, setShowAddModal] = useState(false);
  const [editingProduct, setEditingProduct] = useState<ProductResponse | null>(
    null,
  );

  // Archived products are included and filtered client-side.
  const {
    data: allProducts = [],
    isLoading: productsLoading,
    isError: productsError,
  } = useProducts({ includeArchived: true }, { handlesError: true }); // rendered as the error state below

  const products = useMemo(() => {
    let filtered = allProducts;
    if (searchTerm) {
      const search = searchTerm.toLowerCase();
      filtered = filtered.filter((p) => p.name.toLowerCase().includes(search));
    }
    if (categoryFilter !== "all") {
      filtered = filtered.filter((p) => p.category.id === categoryFilter);
    }
    return filtered;
  }, [allProducts, searchTerm, categoryFilter]);

  const { data: categories = [] } = useCategories();
  const { data: locations = [] } = useLocations();

  // ProductForm reports these mutations' errors itself (field mapping).
  const createProduct = useCreateProduct({ handlesError: true });
  const updateProduct = useUpdateProduct({ handlesError: true });

  const handleCreateProduct = async (
    data: SaveProductRequest,
  ): Promise<void> => {
    await createProduct.mutateAsync(data);
    toast.success(t("products.created"));
    setShowAddModal(false);
  };

  const handleUpdateProduct = async (
    data: SaveProductRequest,
  ): Promise<void> => {
    if (!editingProduct) return;
    // SaveProductRequest is a structural superset of the create payload today;
    // the form emits the shared shape for both verbs.
    await updateProduct.mutateAsync({ id: editingProduct.id, data });
    toast.success(t("products.updated"));
    setEditingProduct(null);
  };

  // The header is rendered once; only the body below it changes with state.
  let body: ReactElement;
  if (productsLoading) {
    body = <ProductsGridSkeleton count={9} />;
  } else if (productsError) {
    body = (
      <div className="bg-red-50 border border-red-200 rounded-lg p-4 text-red-700">
        {t("products.loadFailed")}
      </div>
    );
  } else {
    body = (
      <>
        <div className="flex gap-4 mb-6">
          <SearchInput
            placeholder={t("products.searchPlaceholder")}
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="flex-1"
          />
          <div>
            <Select
              value={categoryFilter}
              onChange={(e) => setCategoryFilter(e.target.value)}
            >
              <option value="all">{t("products.allCategories")}</option>
              {categories.map((cat) => (
                <option key={cat.id} value={cat.id}>
                  {cat.name}
                </option>
              ))}
            </Select>
          </div>
        </div>

        <div className="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4">
          {products.map((product: ProductResponse) => (
            <button
              type="button"
              key={product.id}
              className="bg-white rounded-xl p-4 pb-5 shadow-sm border border-stone-200 border-l-4 hover:border-amber-400 hover:border-l-4 transition-colors cursor-pointer text-left flex flex-col"
              style={{
                borderLeftColor: getCategoryColor(product.category.name),
              }}
              onClick={() => setEditingProduct(product)}
            >
              <div className="flex justify-between items-start">
                <span className="px-2 py-1 bg-stone-100 rounded text-xs text-stone-600">
                  {product.category.name}
                </span>
                <span
                  className={`text-sm ${product.active ? "text-green-600" : "text-stone-400"}`}
                >
                  {product.active
                    ? t("products.active")
                    : t("products.archived")}
                </span>
              </div>
              <h3 className="font-semibold text-stone-800 mt-3">
                {product.name}
              </h3>
              <div className="space-y-1 text-sm text-stone-500 mt-2">
                {firstBarcode(product) && (
                  <p>
                    {t("products.barcode", { code: firstBarcode(product) })}
                  </p>
                )}
                <p>{t("products.unit", { unit: product.unit })}</p>
                {product.default_expiry_days && (
                  <p>
                    {t("products.expiryDays", {
                      days: product.default_expiry_days,
                    })}
                  </p>
                )}
                <p>
                  {t("products.location", {
                    name: product.default_location.name,
                  })}
                </p>
                {product.min_stock > 0 && (
                  <p>{t("products.minStock", { count: product.min_stock })}</p>
                )}
              </div>
            </button>
          ))}
        </div>

        {products.length === 0 && (
          <div className="text-center py-12 text-stone-500">
            {t("products.noneFound")}
          </div>
        )}
      </>
    );
  }

  return (
    <div className="p-8">
      <PageHeader
        title={t("products.title")}
        subtitle={t("products.subtitle")}
        actions={
          <Button variant="dark" onClick={() => setShowAddModal(true)}>
            <Icons.Plus />
            {t("products.newProduct")}
          </Button>
        }
      />

      {body}

      {showAddModal && (
        <Modal
          title={t("products.newProduct")}
          onClose={() => setShowAddModal(false)}
        >
          <ProductForm
            categories={categories}
            locations={locations}
            onSubmit={handleCreateProduct}
            onCancel={() => setShowAddModal(false)}
            isSubmitting={createProduct.isPending}
          />
        </Modal>
      )}

      {editingProduct && (
        <Modal
          title={t("products.editProduct")}
          onClose={() => setEditingProduct(null)}
        >
          <ProductForm
            product={editingProduct}
            categories={categories}
            locations={locations}
            onSubmit={handleUpdateProduct}
            onCancel={() => setEditingProduct(null)}
            isSubmitting={updateProduct.isPending}
          />
        </Modal>
      )}
    </div>
  );
}
