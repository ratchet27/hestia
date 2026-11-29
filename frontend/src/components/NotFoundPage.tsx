import type { ReactElement } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router-dom";
import { paths } from "../paths";

export function NotFoundPage(): ReactElement {
  const { t } = useTranslation();
  return (
    <div className="p-8">
      <h2 className="text-3xl font-bold text-stone-800">
        {t("notFound.title")}
      </h2>
      <p className="text-stone-500 mt-1 mb-4">{t("notFound.message")}</p>
      <Link
        to={paths.home}
        className="text-sm text-brand-strong hover:underline"
      >
        {t("notFound.back")}
      </Link>
    </div>
  );
}
