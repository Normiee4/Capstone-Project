import type { Metadata } from "next"
import { Inter, IBM_Plex_Mono } from "next/font/google"
import "./globals.css"
import { ThemeProvider } from "@/components/theme-provider"
import { QueryProvider } from "@/components/query-provider"
import { WorkspaceProvider } from "@/lib/workspace/store"
import { AppShell } from "@/components/shell/AppShell"
import { cn } from "@/lib/utils"

const inter = Inter({
  subsets: ["latin"],
  variable: "--font-sans",
})

const ibmPlexMono = IBM_Plex_Mono({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-mono",
})

export const metadata: Metadata = {
  title: "iFixz Workspace — Centralized Digital Workspace",
  description:
    "Enterprise centralized workspace for ETL data pipelines, module registry, inventory operations, and backups.",
}

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode
}>) {
  return (
    <html
      lang="en"
      suppressHydrationWarning
      className={cn("antialiased", inter.variable, ibmPlexMono.variable, "font-sans")}
    >
      <body>
        <QueryProvider>
          <ThemeProvider>
            <WorkspaceProvider>
              <AppShell>{children}</AppShell>
            </WorkspaceProvider>
          </ThemeProvider>
        </QueryProvider>
      </body>
    </html>
  )
}
