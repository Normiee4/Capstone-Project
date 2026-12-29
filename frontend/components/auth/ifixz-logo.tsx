import Image from "next/image"
import { cn } from "@/lib/utils"

/** The iFixz logo is white; on light surfaces it is tinted dark so it stays visible. */
export function IfixzLogo({
  className,
  onDark,
}: {
  className?: string
  onDark?: boolean
}) {
  return (
    <Image
      src="/ifixz-logo.png"
      alt="iFixz Enterprise Co."
      width={570}
      height={300}
      priority
      draggable={false}
      className={cn(
        "h-auto select-none",
        !onDark &&
          "opacity-80 brightness-0 dark:opacity-100 dark:brightness-100",
        className
      )}
    />
  )
}
