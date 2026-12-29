import * as React from "react"
import { AlertCircle, CheckCircle2, type LucideIcon } from "lucide-react"
import { IfixzLogo } from "@/components/auth/ifixz-logo"
import { SourcesDiagram } from "@/components/auth/sources-diagram"
import { ThemeToggle } from "@/components/theme-toggle"
import { Input } from "@/components/ui/input"
import { cn } from "@/lib/utils"

/**
 * Split sign-in layout from the Zentra prototype: a dark brand panel with the
 * sources diagram on large screens, and the form on the right.
 */
export function AuthLayout({
  title,
  description,
  children,
}: {
  title: string
  description: string
  children: React.ReactNode
}) {
  return (
    <div className="grid min-h-dvh bg-background text-foreground lg:grid-cols-[1.05fr_1fr]">
      <section className="relative m-3 hidden animate-in overflow-hidden rounded-3xl bg-gradient-to-br from-[#16303f] via-[#122634] to-[#0b1822] p-12 text-white shadow-float duration-700 ease-fluid fade-in-0 slide-in-from-left-4 motion-reduce:animate-none lg:flex lg:flex-col [&_rect.fill-primary]:fill-[hsl(192_50%_42%)]">
        <IfixzLogo
          onDark
          className="w-40 drop-shadow-[0_0_18px_rgba(94,231,255,0.25)] xl:w-44"
        />
        <div className="mt-auto">
          <div className="max-w-md">
            <h1 className="text-3xl leading-tight font-semibold tracking-tight">
              Track your inventory, your orders, and your suppliers in one
              place.
            </h1>
            <p className="mt-3 text-sm leading-relaxed text-slate-400">
              Information from Bitrix24 and from files you upload is checked for
              mistakes before it&apos;s saved.
            </p>
          </div>
          <SourcesDiagram />
        </div>
        <p className="mt-auto pt-10 text-xs text-slate-500">
          iFixz Workspace · Powered by Zentra
        </p>
      </section>

      <section className="relative flex min-w-0 flex-col items-center px-5 pt-[max(5rem,env(safe-area-inset-top))] pb-16 sm:px-10">
        <div className="absolute top-[max(1.25rem,env(safe-area-inset-top))] right-5 sm:top-8 sm:right-8">
          <ThemeToggle />
        </div>
        {/* my-auto centers vertically without pushing the top off-screen
            when the content is taller than the window. */}
        <div className="my-auto w-full max-w-md animate-in duration-700 ease-fluid fade-in-0 slide-in-from-bottom-3 motion-reduce:animate-none">
          <div className="mb-8 flex items-center gap-3 lg:hidden">
            <IfixzLogo className="w-28" />
            <span className="border-l border-border pl-3 text-xs text-muted-foreground">
              Workspace
              <br />
              Powered by Zentra
            </span>
          </div>
          <h2 className="text-2xl font-semibold tracking-tight">{title}</h2>
          <p className="mt-1 text-sm text-muted-foreground">{description}</p>
          <div className="mt-6">{children}</div>
        </div>
      </section>
    </div>
  )
}

export function AuthAlert({
  tone,
  children,
}: {
  tone: "error" | "success"
  children: React.ReactNode
}) {
  const Icon = tone === "error" ? AlertCircle : CheckCircle2
  return (
    <div
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "flex animate-in items-start gap-2.5 rounded-2xl border px-4 py-3 text-sm duration-300 fade-in-0 slide-in-from-top-1",
        tone === "error"
          ? "border-destructive/30 bg-destructive/5 text-destructive"
          : "border-success/30 bg-success/5 text-success"
      )}
    >
      <Icon className="mt-0.5 size-4 shrink-0" />
      <span>{children}</span>
    </div>
  )
}

/** A rounded field with a leading icon and room for a trailing button. */
export function IconInput({
  icon: Icon,
  trailing,
  className,
  ...props
}: React.ComponentProps<typeof Input> & {
  icon: LucideIcon
  trailing?: React.ReactNode
}) {
  return (
    <div className="relative">
      <Icon className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        className={cn("h-11 pl-10", trailing ? "pr-12" : undefined, className)}
        {...props}
      />
      {trailing ? (
        <div className="absolute inset-y-0 right-0.5 flex items-center">
          {trailing}
        </div>
      ) : null}
    </div>
  )
}
