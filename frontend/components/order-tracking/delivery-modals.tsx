"use client"

import * as React from "react"
import { Banner, Modal, PillButton } from "@/components/ui/workspace-ui"
import type { ApiError } from "@/lib/api/client"
import { checkFailure } from "@/lib/order-tracking/failures"
import type { DeliverySlot } from "@/lib/order-tracking/types"
import { useWorkspace } from "@/lib/workspace/store"
import { useDeliveryContext } from "./DeliveryProvider"

const INPUT_CLASS =
  "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm text-foreground disabled:cursor-not-allowed disabled:opacity-60"

const MAX_PHOTO_BYTES = 5 * 1024 * 1024
const PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"]

function today(): string {
  const now = new Date()
  const local = new Date(now.getTime() - now.getTimezoneOffset() * 60_000)
  return local.toISOString().slice(0, 10)
}

function Field({
  label,
  hint,
  invalid = false,
  children,
}: {
  label: string
  hint?: string
  invalid?: boolean
  children: React.ReactNode
}) {
  return (
    <label className="block space-y-1.5">
      <span className="text-xs font-medium text-foreground-2">{label}</span>
      {children}
      {hint ? (
        <span
          className={`block text-[11px] ${invalid ? "text-danger" : "text-muted-foreground"}`}
        >
          {hint}
        </span>
      ) : null}
    </label>
  )
}

export function ScheduleDeliveryModal({ onClose }: { onClose: () => void }) {
  const { deal, schedule, scheduling } = useDeliveryContext()
  const { pushToast } = useWorkspace()

  const [date, setDate] = React.useState(today)
  const [slot, setSlot] = React.useState<DeliverySlot>("AM")
  const [address, setAddress] = React.useState(deal.client.address ?? "")
  const [personnel, setPersonnel] = React.useState("")
  const [boxes, setBoxes] = React.useState("1")
  const [vehicle, setVehicle] = React.useState("")
  const [remarks, setRemarks] = React.useState("")
  const [error, setError] = React.useState<{
    title: string
    description: string
  } | null>(null)

  const crew = personnel
    .split(",")
    .map((name) => name.trim())
    .filter(Boolean)
  const boxCount = Number(boxes)
  const canSubmit =
    !scheduling &&
    date !== "" &&
    address.trim() !== "" &&
    crew.length >= 1 &&
    crew.length <= 10 &&
    Number.isInteger(boxCount) &&
    boxCount >= 1 &&
    boxCount <= 999

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit) return
    setError(null)
    try {
      await schedule({
        schedule_date: date,
        slot,
        address: address.trim(),
        personnel: crew,
        box_count: boxCount,
        vehicle_type: vehicle.trim() || undefined,
        remarks: remarks.trim() || undefined,
      })
      pushToast({ tone: "ok", title: `Delivery scheduled for ${date} ${slot}` })
      onClose()
    } catch (caught) {
      const failure = checkFailure(caught as ApiError)
      setError(failure)
      pushToast({
        tone: "danger",
        title: "Couldn't schedule the delivery",
        detail: failure.description,
      })
    }
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!scheduling) onClose()
      }}
      title="Schedule delivery"
      subtitle={`${deal.deal_number}, ${deal.client.name ?? "client not recorded"}`}
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={scheduling}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="schedule-delivery-form"
            size="sm"
            disabled={!canSubmit}
          >
            {scheduling ? "Scheduling…" : "Schedule delivery"}
          </PillButton>
        </>
      }
    >
      <form
        id="schedule-delivery-form"
        onSubmit={(event) => void submit(event)}
        className="space-y-4"
      >
        {error ? (
          <Banner
            tone="danger"
            title={error.title}
            description={error.description}
          />
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="Date *">
            <input
              autoFocus
              type="date"
              required
              value={date}
              disabled={scheduling}
              onChange={(event) => setDate(event.target.value)}
              className={INPUT_CLASS}
            />
          </Field>
          <fieldset className="space-y-1.5">
            <legend className="text-xs font-medium text-foreground-2">
              Slot *
            </legend>
            <div className="flex gap-2">
              {(["AM", "PM"] as const).map((value) => (
                <label
                  key={value}
                  className="flex h-10 flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl border border-border bg-background text-sm text-foreground has-[:checked]:border-signal has-[:checked]:bg-signal-soft has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60"
                >
                  <input
                    type="radio"
                    name="slot"
                    value={value}
                    checked={slot === value}
                    disabled={scheduling}
                    onChange={() => setSlot(value)}
                    className="accent-signal"
                  />
                  {value}
                </label>
              ))}
            </div>
          </fieldset>
        </div>

        <Field label="Address *">
          <textarea
            required
            rows={2}
            maxLength={500}
            value={address}
            disabled={scheduling}
            onChange={(event) => setAddress(event.target.value)}
            className={`${INPUT_CLASS} resize-y`}
          />
        </Field>

        <Field
          label="Delivery crew *"
          invalid={crew.length > 10}
          hint={
            crew.length > 10
              ? `${crew.length} names entered. A delivery takes up to 10.`
              : "Separate names with commas, up to 10."
          }
        >
          <input
            required
            value={personnel}
            disabled={scheduling}
            onChange={(event) => setPersonnel(event.target.value)}
            className={INPUT_CLASS}
          />
        </Field>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="Boxes *" hint="One sticker prints per box.">
            <input
              type="number"
              required
              min={1}
              max={999}
              step={1}
              value={boxes}
              disabled={scheduling}
              onChange={(event) => setBoxes(event.target.value)}
              className={INPUT_CLASS}
            />
          </Field>
          <Field label="Vehicle">
            <input
              maxLength={50}
              value={vehicle}
              disabled={scheduling}
              onChange={(event) => setVehicle(event.target.value)}
              className={INPUT_CLASS}
            />
          </Field>
        </div>

        <Field label="Remarks">
          <textarea
            rows={2}
            maxLength={500}
            value={remarks}
            disabled={scheduling}
            onChange={(event) => setRemarks(event.target.value)}
            className={`${INPUT_CLASS} resize-y`}
          />
        </Field>
      </form>
    </Modal>
  )
}

export function ConfirmDeliveryModal({ onClose }: { onClose: () => void }) {
  const { deal, isCod, confirm, confirming } = useDeliveryContext()
  const { pushToast } = useWorkspace()

  const [photo, setPhoto] = React.useState<File | null>(null)
  const [preview, setPreview] = React.useState<string | null>(null)
  const [photoError, setPhotoError] = React.useState<string | null>(null)
  const [amount, setAmount] = React.useState("")
  const [error, setError] = React.useState<{
    title: string
    description: string
  } | null>(null)

  React.useEffect(() => {
    return () => {
      if (preview) URL.revokeObjectURL(preview)
    }
  }, [preview])

  function pickPhoto(file: File | undefined) {
    setPhotoError(null)
    setPhoto(null)
    setPreview(null)
    if (!file) return
    if (!PHOTO_TYPES.includes(file.type)) {
      setPhotoError("Use a JPG, PNG or WebP photo.")
      return
    }
    if (file.size > MAX_PHOTO_BYTES) {
      setPhotoError("The photo must be 5 MB or smaller.")
      return
    }
    setPhoto(file)
    setPreview(URL.createObjectURL(file))
  }

  const amountValid = !isCod || /^\d+(\.\d{1,2})?$/.test(amount.trim())
  const canSubmit = !confirming && photo !== null && amountValid

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    if (!canSubmit || !photo) return
    setError(null)
    try {
      await confirm(photo, isCod ? amount.trim() : null)
      pushToast({ tone: "ok", title: "Delivery confirmed" })
      onClose()
    } catch (caught) {
      const failure = checkFailure(caught as ApiError)
      setError(failure)
      pushToast({
        tone: "danger",
        title: "Couldn't confirm the delivery",
        detail: failure.description,
      })
    }
  }

  return (
    <Modal
      open
      onClose={() => {
        if (!confirming) onClose()
      }}
      title="Confirm delivery"
      subtitle="Confirming removes the items from stock and marks Delivery as ready. You cannot undo it."
      footer={
        <>
          <PillButton
            type="button"
            variant="ghost"
            size="sm"
            disabled={confirming}
            onClick={onClose}
          >
            Cancel
          </PillButton>
          <PillButton
            type="submit"
            form="confirm-delivery-form"
            size="sm"
            disabled={!canSubmit}
          >
            {confirming ? "Confirming…" : "Confirm delivery"}
          </PillButton>
        </>
      }
    >
      <form
        id="confirm-delivery-form"
        onSubmit={(event) => void submit(event)}
        className="space-y-4"
      >
        {error ? (
          <Banner
            tone="danger"
            title={error.title}
            description={error.description}
          />
        ) : null}

        <Field
          label="Proof of delivery photo *"
          hint="JPG, PNG or WebP, up to 5 MB."
        >
          <input
            autoFocus
            type="file"
            required
            accept={PHOTO_TYPES.join(",")}
            disabled={confirming}
            onChange={(event) => pickPhoto(event.target.files?.[0])}
            className="block w-full text-sm text-foreground-2 file:mr-3 file:h-9 file:cursor-pointer file:rounded-lg file:border file:border-border-soft file:bg-surface-warm file:px-3.5 file:text-xs file:font-medium file:text-foreground-2 hover:file:border-border"
          />
        </Field>
        {photoError ? (
          <p role="alert" className="text-xs text-danger">
            {photoError}
          </p>
        ) : null}
        {preview ? (
          <div className="w-fit overflow-hidden rounded-lg border border-border-soft">
            {/* A local object URL, so next/image cannot optimise it. */}
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={preview}
              alt="Selected proof of delivery photo"
              className="max-h-48 w-auto object-contain"
            />
          </div>
        ) : null}

        {isCod ? (
          <Field
            label="Cash collected (₱) *"
            hint={`${deal.deal_number} is cash on delivery.`}
          >
            <input
              inputMode="decimal"
              required
              value={amount}
              disabled={confirming}
              onChange={(event) => setAmount(event.target.value)}
              placeholder="0.00"
              className={`${INPUT_CLASS} font-mono`}
            />
          </Field>
        ) : null}
      </form>
    </Modal>
  )
}
