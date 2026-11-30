import Link from "next/link"
import { Layers } from "lucide-react"
import { ThemeToggle } from "@/components/theme-toggle"

interface AuthShellProps {
  title: string
  description: string
  children: React.ReactNode
}

export function AuthShell({ title, description, children }: AuthShellProps) {
  return (
    <div className="grid min-h-svh lg:grid-cols-[1.05fr_1fr]">
      <aside className="relative hidden flex-col justify-between border-r border-border bg-muted/35 p-10 lg:flex">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-0 opacity-40 dark:opacity-20"
          style={{
            backgroundImage:
              "linear-gradient(to right, var(--border) 1px, transparent 1px), linear-gradient(to bottom, var(--border) 1px, transparent 1px)",
            backgroundSize: "48px 48px",
          }}
        />
        <div className="relative z-10 flex items-center gap-2.5">
          <span className="flex size-8 items-center justify-center rounded-md border border-border bg-background text-foreground shadow-xs">
            <Layers className="size-4" />
          </span>
          <span className="text-sm font-semibold tracking-tight">
            Operations Registry
          </span>
        </div>

        <div className="relative z-10 max-w-md space-y-6">
          <h1 className="text-3xl font-semibold tracking-tight text-foreground">
            Department modules, validation rules, and external system status in
            one workspace.
          </h1>
          <div className="grid grid-cols-2 gap-3 pt-2">
            <div className="rounded-lg border border-border bg-background/90 p-4">
              <div className="font-mono text-xs text-muted-foreground">
                01 / Registry
              </div>
              <p className="mt-1.5 text-sm font-medium text-foreground">
                Schema fields and CSV imports
              </p>
            </div>
            <div className="rounded-lg border border-border bg-background/90 p-4">
              <div className="font-mono text-xs text-muted-foreground">
                02 / Integration hub
              </div>
              <p className="mt-1.5 text-sm font-medium text-foreground">
                Connected system health tracking
              </p>
            </div>
          </div>
        </div>

        <div className="relative z-10 flex items-center justify-between text-xs text-muted-foreground">
          <span>Role-scoped workspace access</span>
          <span className="font-mono">API v1</span>
        </div>
      </aside>

      <main className="flex flex-col justify-between p-6 sm:p-10">
        <div className="flex items-center justify-between">
          <Link
            href="/login"
            className="flex items-center gap-2 text-sm font-semibold tracking-tight lg:invisible"
          >
            <span className="flex size-7 items-center justify-center rounded-md border border-border bg-background">
              <Layers className="size-3.5" />
            </span>
            Operations Registry
          </Link>
          <ThemeToggle />
        </div>

        <div className="mx-auto w-full max-w-sm py-8">
          <div className="mb-6 space-y-1.5">
            <h2 className="text-2xl font-semibold tracking-tight text-foreground">
              {title}
            </h2>
            <p className="text-sm text-muted-foreground">{description}</p>
          </div>
          {children}
        </div>

        <div className="text-center text-xs text-muted-foreground lg:text-left">
          Press <kbd className="rounded border border-border px-1.5 py-0.5 font-mono text-[11px]">D</kbd> to switch theme.
        </div>
      </main>
    </div>
  )
}
