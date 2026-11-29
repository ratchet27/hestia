import { getApiBarcodesLookup } from "../generated/barcodes/barcodes";
import type { ProductResponse } from "../generated/models";
import { unwrap } from "./unwrap";

/** Resolves a barcode to its product; an unknown barcode rejects with a 404 `ApiError`. */
export async function lookupBarcode(barcode: string): Promise<ProductResponse> {
  return unwrap(await getApiBarcodesLookup(barcode));
}
