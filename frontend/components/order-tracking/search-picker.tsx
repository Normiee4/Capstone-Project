"use client"

import * as React from "react"
import { Search, X } from "lucide-react"
import { cn } from "@/lib/utils"

export const FIELD_CLASS =
  "w-full rounded-full border border-transparent bg-muted px-4 py-2 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-200 outline-none hover:border-border focus-visible:border-ring/40 focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/15 disabled:cursor-not-allowed disabled:opacity-60 [&:is(textarea)]:rounded-2xl"

export interface PickerOption {
  id: number
  code: string
  name: string
  note?: string
}

// A search box with a result list. The list sits in the page flow because the
// modal body scrolls and would cut off a floating one.
export function SearchPicker({
  label,
  placeholder,
  selected,
  options,
  isLoading,
  isError,
  query,
  onQueryChange,
  open,
  onOpenChange,
  onSelect,
  onClear,
  createLabel,
  onCreate,
  disabled = false,
}: {
  label: string
  placeholder: string
  selected: PickerOption | null
  options: PickerOption[]
  isLoading: boolean
  isError: boolean
  query: string
  onQueryChange: (value: string) => void
  open: boolean
  onOpenChange: (open: boolean) => void
  onSelect: (id: number) => void
  onClear: () => void
  createLabel: string
  onCreate: () => void
  disabled?: boolean
}) {
  const id = React.useId()
  const [active, setActive] = React.useState(0)
  const current = Math.min(active, options.length - 1)

  if (selected) {
    return (
      <div className="flex items-center justify-between gap-2 rounded-full border border-transparent bg-muted py-0.5 pr-1 pl-4">
        <p className="min-w-0 py-1 text-sm text-foreground">
          <span className="font-mono text-xs text-muted-foreground">
            {selected.code}
          </span>{" "}
          {selected.name}
        </p>
        <button
          type="button"
          disabled={disabled}
          onClick={onClear}
          aria-label={`Change ${label}: ${selected.name}`}
          className="flex size-9 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-40"
        >
          <X aria-hidden="true" className="size-4" />
        </button>
      </div>
    )
  }

  function onKeyDown(event: React.KeyboardEvent) {
    if (event.key === "Escape" && open) {
      // Close only the list. The modal also listens for Escape.
      event.stopPropagation()
      onOpenChange(false)
    } else if (event.key === "ArrowDown") {
      event.preventDefault()
      onOpenChange(true)
      setActive(Math.max(0, Math.min(current + 1, options.length - 1)))
    } else if (event.key === "ArrowUp") {
      event.preventDefault()
      setActive(Math.max(current - 1, 0))
    } else if (event.key === "Enter") {
      // Never submit the whole form from a search box.
      event.preventDefault()
      const option = options[current]
      if (open && !isLoading && option) onSelect(option.id)
    }
  }

  return (
    <div
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) {
          onOpenChange(false)
        }
      }}
    >
      <div className="relative">
        <Search
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <input
          role="combobox"
          aria-label={label}
          aria-expanded={open}
          aria-controls={`${id}-list`}
          aria-autocomplete="list"
          aria-activedescendant={
            open && options[current]
              ? `${id}-${options[current].id}`
              : undefined
          }
          autoComplete="off"
          value={query}
          disabled={disabled}
          maxLength={255}
          placeholder={placeholder}
          onFocus={() => onOpenChange(true)}
          onClick={() => onOpenChange(true)}
          onChange={(event) => {
            setActive(0)
            onQueryChange(event.target.value)
            onOpenChange(true)
          }}
          onKeyDown={onKeyDown}
          className={cn(FIELD_CLASS, "pl-9")}
        />
      </div>
      {open ? (
        <div className="mt-1 overflow-hidden rounded-xl border border-border bg-card">
          <ul
            id={`${id}-list`}
            role="listbox"
            aria-label={label}
            className="max-h-44 overflow-y-auto"
          >
            {options.map((option, index) => (
              <li
                key={option.id}
                id={`${id}-${option.id}`}
                role="option"
                aria-selected={index === current}
                // Keeps focus in the input so the list does not close first.
                onMouseDown={(event) => event.preventDefault()}
                onMouseEnter={() => setActive(index)}
                onClick={() => onSelect(option.id)}
                className={cn(
                  "cursor-pointer px-3 py-2 text-sm text-foreground",
                  index === current && "bg-surface-warm"
                )}
              >
                <span className="font-mono text-xs text-muted-foreground">
                  {option.code}
                </span>{" "}
                {option.name}
                {option.note ? (
                  <span className="block text-xs text-muted-foreground">
                    {option.note}
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
          {options.length === 0 ? (
            <p
              role="status"
              className="px-3 py-2 text-xs text-muted-foreground"
            >
              {isLoading
                ? "Searching…"
                : isError
                  ? "The list could not load. Type again to retry."
                  : "No matches."}
            </p>
          ) : null}
          <button
            type="button"
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => {
              onOpenChange(false)
              onCreate()
            }}
            className="w-full border-t border-border-soft px-3 py-2 text-left text-xs font-medium text-signal hover:bg-surface-warm"
          >
            {createLabel}
          </button>
        </div>
      ) : null}
    </div>
  )
}
