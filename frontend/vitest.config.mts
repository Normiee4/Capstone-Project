import { defineConfig } from "vitest/config"
import react from "@vitejs/plugin-react"

// Set up as in node_modules/next/dist/docs/01-app/02-guides/testing/vitest.md,
// with Vite's own tsconfig paths in place of vite-tsconfig-paths.
export default defineConfig({
  plugins: [react()],
  resolve: { tsconfigPaths: true },
  test: {
    environment: "jsdom",
    exclude: ["node_modules/**", ".next/**", ".agents/**"],
  },
})
