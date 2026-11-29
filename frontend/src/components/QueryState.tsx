import type { ReactElement, ReactNode } from "react";
import { useTranslation } from "react-i18next";

interface QueryStateProps {
  isLoading: boolean;
  isError: boolean;
  /** Replaces the plain "Loading..." line, e.g. with a skeleton. */
  loading?: ReactNode;
  /** Translated text for the error box; defaults to `common.loadFailed`. */
  errorMessage?: string;
  children: ReactNode;
}

/**
 * The loading, error and loaded states of a query-backed section, in that
 * order. The query it reports on must be opted out of the global toast
 * (`{ handlesError: true }`): this error box is then its one reaction.
 */
export function QueryState({
  isLoading,
  isError,
  loading,
  errorMessage,
  children,
}: QueryStateProps): ReactElement {
  const { t } = useTranslation();

  if (isLoading) {
    return (
      <>
        {loading ?? (
          <div role="status" className="text-stone-500">
            {t("common.loading")}
          </div>
        )}
      </>
    );
  }
  if (isError) {
    return (
      <div className="bg-red-50 border border-red-200 rounded-lg p-4 text-red-700">
        {errorMessage ?? t("common.loadFailed")}
      </div>
    );
  }
  return <>{children}</>;
}
