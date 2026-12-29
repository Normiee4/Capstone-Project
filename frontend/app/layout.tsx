import type { Metadata } from "next"
import { Geist, IBM_Plex_Mono } from "next/font/google"
import "./globals.css"
import { ThemeProvider } from "@/components/theme-provider"
import { QueryProvider } from "@/components/query-provider"
import { AuthProvider } from "@/lib/auth"
import { WorkspaceProvider } from "@/lib/workspace/store"
import { AppShell } from "@/components/shell/AppShell"
import { cn } from "@/lib/utils"

const geist = Geist({
  subsets: ["latin"],
  variable: "--font-geist",
})

const ibmPlexMono = IBM_Plex_Mono({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-plex-mono",
})

export const metadata: Metadata = {
  title: "Zentra Integration — Integration Platform as a Service",
  description:
    "Zentra Integration, an Integration Platform as a Service for module registry, data pipelines, and external connected systems.",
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
      className={cn(
        "antialiased",
        geist.variable,
        ibmPlexMono.variable,
        "font-sans"
      )}
    >
      <body>
        <QueryProvider>
          <ThemeProvider>
            <AuthProvider>
              <WorkspaceProvider>
                <AppShell>{children}</AppShell>
              </WorkspaceProvider>
            </AuthProvider>
          </ThemeProvider>
        </QueryProvider>
      </body>
    </html>
  )
}
