import toast from "react-hot-toast";
import { useTranslation } from "react-i18next";
import type { SaveProductRequest } from "../../../api/generated/models";
import { useCategories } from "../../../api/queries/categories";
import { useLocations } from "../../../api/queries/locations";
import { useCreateProduct } from "../../../api/queries/products";
import { Modal } from "../../../components/Modal";
import { ProductForm } from "../../products/ProductForm";

interface CreateProductModalProps {
  initialBarcode: string;
  onSuccess: () => void;
  onCancel: () => void;
}

export function CreateProductModal({
  initialBarcode,
  onSuccess,
  onCancel,
}: CreateProductModalProps) {
  const { t } = useTranslation();
  const { data: categories = [] } = useCategories();
  const { data: locations = [] } = useLocations();
  // ProductForm reports this mutation's errors itself (field mapping).
  const createProduct = useCreateProduct({ handlesError: true });

  const handleSubmit = async (data: SaveProductRequest): Promise<void> => {
    await createProduct.mutateAsync(data);
    toast.success(t("products.created"));
    onSuccess();
  };

  return (
    <Modal title={t("products.newProduct")} onClose={onCancel}>
      <ProductForm
        initialBarcode={initialBarcode}
        categories={categories}
        locations={locations}
        onSubmit={handleSubmit}
        onCancel={onCancel}
        isSubmitting={createProduct.isPending}
      />
    </Modal>
  );
}
