/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Prefix for API requests. Leave unset: the app is single-origin and the backend has no CORS (see `.env.example`). */
  readonly VITE_API_BASE_URL?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
