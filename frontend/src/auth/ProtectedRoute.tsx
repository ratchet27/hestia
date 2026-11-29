import type { ReactElement } from "react";
import { useTranslation } from "react-i18next";
import { Navigate } from "react-router-dom";
import { Button } from "../components/ui/Button";
import { paths } from "../paths";
import { useAuth } from "./hooks";

const SCREEN =
  "min-h-screen bg-stone-900 flex flex-col items-center justify-center gap-4 text-stone-400";

/**
 * Renders `children` for a signed-in user, sends an anonymous one to the login
 * page, and shows a retry screen when the session check itself failed (so a
 * server or network error never looks like being signed out).
 */
export function ProtectedRoute({
  children,
}: {
  children: ReactElement;
}): ReactElement {
  const { t } = useTranslation();
  const { user, isLoading, isError, retry } = useAuth();

  if (isLoading) {
    return <div className={SCREEN}>{t("common.loading")}</div>;
  }
  if (isError) {
    return (
      <div className={SCREEN}>
        <p>{t("auth.sessionError")}</p>
        <Button onClick={retry}>{t("auth.retry")}</Button>
      </div>
    );
  }
  if (!user) {
    return <Navigate to={paths.login} replace />;
  }
  return children;
}
