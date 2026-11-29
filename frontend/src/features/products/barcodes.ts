import type {
  BarcodeResponse,
  ProductResponse,
} from "../../api/generated/models";

// The API serialises `barcodes` as an array, except right after a PUT that
// drops a barcode: the Doctrine collection keeps its gapped keys and the JSON
// becomes an object keyed by index (the generated type says so). Normalise
// once here instead of at every read site.
export function barcodesOf(
  product: Pick<ProductResponse, "barcodes"> | undefined,
): BarcodeResponse[] {
  const barcodes = product?.barcodes;
  if (!barcodes) return [];
  return Array.isArray(barcodes) ? barcodes : Object.values(barcodes);
}
