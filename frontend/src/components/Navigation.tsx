import type { ReactElement } from "react";
import { useTranslation } from "react-i18next";
import { NavLink } from "react-router-dom";
import { UserProfile } from "./UserProfile";

export interface NavItem {
  path: string;
  /** i18n key of the label. */
  labelKey: string;
  icon: () => ReactElement;
}

interface NavigationProps {
  // Passed in by `App` from the route table: this folder must not import
  // `routes.tsx`, which imports every feature page.
  items: readonly NavItem[];
}

export function Navigation({ items }: NavigationProps): ReactElement {
  const { t } = useTranslation();

  return (
    <nav className="fixed left-0 top-0 h-full w-56 bg-stone-900 text-stone-300 flex flex-col">
      <div className="p-5 border-b border-stone-700">
        <h1 className="text-xl font-bold text-amber-500 tracking-tight">
          Hestia
        </h1>
        <p className="text-xs text-stone-500 mt-1">{t("nav.tagline")}</p>
      </div>
      <div className="flex-1 py-4">
        {items.map((item) => {
          const Icon = item.icon;
          return (
            <NavLink
              key={item.path}
              to={item.path}
              className={({ isActive }) =>
                `w-full flex items-center gap-3 px-5 py-3 text-left transition-all ${
                  isActive
                    ? "bg-brand-strong text-white"
                    : "hover:bg-stone-800 hover:text-white"
                }`
              }
            >
              <Icon />
              <span className="font-medium">{t(item.labelKey)}</span>
            </NavLink>
          );
        })}
      </div>
      <UserProfile />
    </nav>
  );
}
