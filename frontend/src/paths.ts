// Every route path in the app. Kept free of imports so that pages, the API
// client and the auth guard can use it without a cycle through `routes.tsx`
// (which imports the pages). Navigate with these, never with a string literal.
export const paths = {
  home: "/",
  login: "/login",
  stock: "/stock",
  products: "/products",
  shopping: "/shopping",
  recipes: "/recipes",
  tasks: "/tasks",
  settings: "/settings",
} as const;
