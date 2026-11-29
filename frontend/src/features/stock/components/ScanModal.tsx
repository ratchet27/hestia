import { type KeyboardEvent, useEffect, useRef, useState } from "react";

import { useTranslation } from "react-i18next";
import { ApiError } from "../../../api/client";
import { reportError } from "../../../api/errors";
import type { ProductResponse } from "../../../api/generated/models";
import { lookupBarcode } from "../../../api/queries/barcodes";
import { Modal } from "../../../components/Modal";
import { Button } from "../../../components/ui/Button";
import { Input } from "../../../components/ui/controls";

interface ScanModalProps {
  onProductFound: (product: ProductResponse) => void;
  onBarcodeNotFound: (barcode: string) => void;
  onClose: () => void;
}

export function ScanModal({
  onProductFound,
  onBarcodeNotFound,
  onClose,
}: ScanModalProps) {
  const { t } = useTranslation();
  const [barcode, setBarcode] = useState("");
  const [isLoading, setIsLoading] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    inputRef.current?.focus();
  }, []);

  const handleLookup = async () => {
    const trimmed = barcode.trim();
    if (!trimmed) return;

    setIsLoading(true);
    try {
      onProductFound(await lookupBarcode(trimmed));
    } catch (error) {
      // A plain call, not a TanStack query: no global handler, so this is the one reaction.
      if (error instanceof ApiError && error.type === "BARCODE_NOT_FOUND") {
        onBarcodeNotFound(trimmed);
      } else {
        reportError(error);
      }
    } finally {
      setIsLoading(false);
    }
  };

  const handleKeyDown = (e: KeyboardEvent) => {
    if (e.key === "Enter") {
      e.preventDefault();
      handleLookup();
    }
  };

  return (
    <Modal title={t("scan.title")} onClose={onClose}>
      <div className="space-y-4">
        <Input
          ref={inputRef}
          type="text"
          value={barcode}
          onChange={(e) => setBarcode(e.target.value)}
          onKeyDown={handleKeyDown}
          placeholder={t("scan.placeholder")}
          aria-label={t("scan.placeholder")}
          disabled={isLoading}
        />

        <div className="flex gap-3">
          <Button
            variant="secondary"
            onClick={onClose}
            disabled={isLoading}
            className="flex-1"
          >
            {t("common.cancel")}
          </Button>
          <Button
            onClick={handleLookup}
            disabled={isLoading || !barcode.trim()}
            className="flex-1"
          >
            {isLoading ? (
              <span className="inline-block animate-spin">...</span>
            ) : (
              t("scan.lookup")
            )}
          </Button>
        </div>
      </div>
    </Modal>
  );
}
