import * as React from "react"
import { afterEach, describe, expect, it, vi } from "vitest"
import {
  act,
  cleanup,
  fireEvent,
  render,
  renderHook,
  screen,
  waitFor,
} from "@testing-library/react"
import { QueryClient, QueryClientProvider } from "@tanstack/react-query"
import { useMutation } from "./use-mutation"

afterEach(cleanup)

function wrapper({ children }: { children: React.ReactNode }) {
  const client = new QueryClient({
    defaultOptions: { mutations: { retry: false } },
  })
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>
}

// A request the test finishes by hand, so a second call lands while it is in
// flight. TanStack starts mutationFn a microtask later, so finishing waits for it.
function pendingRequest() {
  let settle: { resolve: (v: string) => void; reject: (e: Error) => void }
  const send = vi.fn(
    () =>
      new Promise<string>((resolve, reject) => {
        settle = { resolve, reject }
      })
  )
  const started = () => vi.waitFor(() => expect(send).toHaveBeenCalled())
  return {
    send,
    finish: async (value: string) => {
      await started()
      settle.resolve(value)
    },
    fail: async (error: Error) => {
      await started()
      settle.reject(error)
    },
  }
}

describe("useMutation", () => {
  // FE-X-01: a fast double-click sends one request.
  it("joins a second mutate made while the first is in flight", async () => {
    const request = pendingRequest()
    const onSuccess = vi.fn()
    const { result } = renderHook(
      () => useMutation({ mutationFn: request.send, onSuccess }),
      { wrapper }
    )

    act(() => {
      result.current.mutate(undefined)
      result.current.mutate(undefined)
    })
    await act(async () => request.finish("ok"))

    expect(request.send).toHaveBeenCalledTimes(1)
    await waitFor(() => expect(result.current.isSuccess).toBe(true))
    expect(onSuccess).toHaveBeenCalledTimes(1)
  })

  it("gives a second mutateAsync the first call's promise", async () => {
    const request = pendingRequest()
    const { result } = renderHook(
      () => useMutation({ mutationFn: request.send }),
      {
        wrapper,
      }
    )

    let first!: Promise<string>
    let second!: Promise<string>
    act(() => {
      first = result.current.mutateAsync(undefined)
      second = result.current.mutateAsync(undefined)
    })
    await act(async () => request.finish("saved"))

    await expect(first).resolves.toBe("saved")
    await expect(second).resolves.toBe("saved")
    expect(request.send).toHaveBeenCalledTimes(1)
  })

  it("sends again once the first request has failed", async () => {
    const request = pendingRequest()
    const { result } = renderHook(
      () => useMutation({ mutationFn: request.send }),
      {
        wrapper,
      }
    )

    act(() => result.current.mutate(undefined))
    await act(async () => request.fail(new Error("offline")))
    await waitFor(() => expect(result.current.error?.message).toBe("offline"))

    act(() => result.current.mutate(undefined))
    await waitFor(() => expect(request.send).toHaveBeenCalledTimes(2))
  })

  it("sends one request when a submit button is double-clicked", async () => {
    const request = pendingRequest()

    function SaveButton() {
      const save = useMutation({ mutationFn: request.send })
      return (
        <button
          disabled={save.isPending}
          onClick={() => save.mutate(undefined)}
        >
          Save
        </button>
      )
    }

    render(<SaveButton />, { wrapper })
    const button = screen.getByRole("button", { name: "Save" })
    fireEvent.click(button)
    fireEvent.click(button)
    await act(async () => request.finish("ok"))

    expect(request.send).toHaveBeenCalledTimes(1)
  })
})
