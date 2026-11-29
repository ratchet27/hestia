import { useTranslation } from "react-i18next";
import { Icons } from "../../../components/Icons";
import { Button } from "../../../components/ui/Button";

interface StockPageHeaderProps {
  expiredCount: number;
  soonCount: number;
  onScanClick: () => void;
  onAddClick: () => void;
}

export function StockPageHeader({
  expiredCount,
  soonCount,
  onScanClick,
  onAddClick,
}: StockPageHeaderProps) {
  const { t } = useTranslation();

  const getSubtitle = () => {
    if (expiredCount > 0) {
      return t("stock.expiredCount", { count: expiredCount });
    }
    if (soonCount > 0) {
      return t("stock.soonExpiring", { count: soonCount });
    }
    return t("stock.allOk");
  };

  return (
    <header className="flex justify-between items-start mb-8">
      <div>
        <h1 className="text-[28px] font-semibold text-ink mb-1">
          {t("stock.title")}
        </h1>
        <p className="text-lg text-ink-muted">{getSubtitle()}</p>
      </div>
      <div className="flex gap-3">
        <Button onClick={onScanClick}>
          <Icons.Scan />
          {t("stock.scan")}
        </Button>
        <Button variant="dark" onClick={onAddClick}>
          <Icons.Plus />
          {t("common.add")}
        </Button>
      </div>
    </header>
  );
}
