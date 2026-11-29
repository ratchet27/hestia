import { defineConfig } from 'orval'

export default defineConfig({
  hestia: {
    input: {
      // The committed spec (`make openapi` in backend/); no running backend needed.
      // API_SPEC_URL overrides it, e.g. with a dev backend's /api/doc.json.
      target: process.env.API_SPEC_URL || '../backend/openapi.json',
    },
    output: {
      mode: 'tags-split',
      target: './src/api/generated',
      schemas: './src/api/generated/models',
      client: 'fetch',
      baseUrl: undefined,
      // Wipe the output first, so a schema dropped from the spec drops its file too.
      clean: true,
      override: {
        mutator: {
          path: './src/api/client.ts',
          name: 'apiFetch',
        },
      },
    },
  },
})
