"use client"

import * as React from "react"
import {
  useMutation as useQueryMutation,
  type DefaultError,
  type UseMutateAsyncFunction,
  type UseMutateFunction,
  type UseMutationOptions,
  type UseMutationResult,
} from "@tanstack/react-query"

// FE-X-01: a fast double-click lands before React re-renders the disabled
// button, so a second call while one is in flight joins the first instead.
export function useMutation<
  TData = unknown,
  TError = DefaultError,
  TVariables = void,
  TContext = unknown,
>(
  options: UseMutationOptions<TData, TError, TVariables, TContext>
): UseMutationResult<TData, TError, TVariables, TContext> {
  const mutation = useQueryMutation(options)
  const { mutateAsync: send } = mutation
  const inFlight = React.useRef<Promise<TData> | null>(null)

  const mutateAsync = React.useCallback<
    UseMutateAsyncFunction<TData, TError, TVariables, TContext>
  >(
    (...args) => {
      inFlight.current ??= send(...args).finally(() => {
        inFlight.current = null
      })
      return inFlight.current
    },
    [send]
  )

  const mutate = React.useCallback<
    UseMutateFunction<TData, TError, TVariables, TContext>
  >(
    (...args) => {
      // mutate never throws; the error is on mutation.error.
      mutateAsync(...args).catch(() => {})
    },
    [mutateAsync]
  )

  return { ...mutation, mutate, mutateAsync }
}
