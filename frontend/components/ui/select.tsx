import * as React from "react"
import { cn } from "@/lib/utils"

// Options need a solid background: Chrome on Windows paints the open list over
// white, so the translucent dark select would show white text on white.
function Select({
  className,
  children,
  ...props
}: React.ComponentProps<"select">) {
  return (
    <select
      data-slot="select"
      className={cn(
        "flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs transition-[color,box-shadow,border-color] outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/25 [&_option]:bg-popover [&_option]:text-popover-foreground",
        className
      )}
      {...props}
    >
      {children}
    </select>
  )
}

export { Select }
