"use client"

import * as React from "react"
import { Moon, Sun } from "lucide-react"
import { useTheme } from "next-themes"
import { cn } from "@/lib/utils"

const emptySubscribe = () => () => {}

/** Sun/moon switch. Flips between light and dark from whatever is showing now. */
export function ThemeToggle({ className }: { className?: string }) {
  const { resolvedTheme, setTheme } = useTheme()
  const mounted = React.useSyncExternalStore(
    emptySubscribe,
    () => true,
    () => false
  )

  const isDark = mounted && resolvedTheme === "dark"

  return (
    <button
      type="button"
      role="switch"
      aria-checked={isDark}
      onClick={() => setTheme(isDark ? "light" : "dark")}
      aria-label={isDark ? "Switch to light mode" : "Switch to dark mode"}
      title="Toggle theme (Press D)"
      className={cn(
        "relative inline-flex h-11 w-[76px] items-center rounded-full border border-border/60 bg-card p-1.5 shadow-soft transition-colors duration-300 hover:bg-muted dark:border-border",
        className
      )}
    >
      <span
        className={cn(
          "absolute top-1.5 left-1.5 grid size-8 place-items-center rounded-full bg-primary text-primary-foreground shadow-soft transition-transform duration-500 ease-fluid motion-reduce:transition-none",
          isDark && "translate-x-8"
        )}
      >
        {isDark ? <Moon className="size-3.5" /> : <Sun className="size-3.5" />}
      </span>
      <Sun
        aria-hidden="true"
        className={cn(
          "ml-2 size-3.5 transition-opacity duration-300",
          isDark ? "opacity-50" : "opacity-0"
        )}
      />
      <Moon
        aria-hidden="true"
        className={cn(
          "mr-2 ml-auto size-3.5 transition-opacity duration-300",
          isDark ? "opacity-0" : "opacity-50"
        )}
      />
    </button>
  )
}
