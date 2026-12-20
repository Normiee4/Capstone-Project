/**
 * An "items" value as lines like "2 x Router @ 150.25", the same text a CSV uses.
 * Null when the value is not an item list.
 */
export function itemLines(value: unknown): string[] | null {
  if (!Array.isArray(value) || value.length === 0) return null

  const lines: string[] = []
  for (const item of value) {
    if (typeof item !== "object" || item === null || !("product_name" in item))
      return null
    const line = item as Record<string, unknown>
    lines.push(`${line.quantity} x ${line.product_name} @ ${line.unit_price}`)
  }
  return lines
}
