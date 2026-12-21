// Saves a fetched Blob (a CSV from apiBlob) under the given file name.
export function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement("a")
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

// Y-m-d in the user's time zone.
export function toIsoDate(date: Date): string {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
  return local.toISOString().slice(0, 10)
}

export function shiftDay(iso: string, days: number): string {
  const [year, month, day] = iso.split("-").map(Number)
  return toIsoDate(new Date(year, month - 1, day + days))
}
