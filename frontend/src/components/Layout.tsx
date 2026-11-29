import type { ReactElement } from "react";
import { Outlet } from "react-router-dom";
import { type NavItem, Navigation } from "./Navigation";

interface LayoutProps {
  navItems: readonly NavItem[];
}

export function Layout({ navItems }: LayoutProps): ReactElement {
  return (
    <div className="min-h-screen bg-stone-100">
      <Navigation items={navItems} />
      <main className="ml-56">
        <Outlet />
      </main>
    </div>
  );
}
