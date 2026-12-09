import axios from "axios"
import { useCallback, useEffect, useState } from "react"

type Block = {
  id: number
  start_date: string
  end_date: string
  reason: string | null
}

const http = axios.create({
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: "XSRF-TOKEN",
  xsrfHeaderName: "X-XSRF-TOKEN",
  headers: {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
})

function errorText(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as {
      message?: string
      errors?: Record<string, string[]>
    } | undefined
    const validation = data?.errors
      ? Object.values(data.errors).flat()[0]
      : undefined
    return validation || data?.message || "Calendar request failed."
  }
  return "Unexpected calendar error."
}

function localDate(d: Date): string {
  return [
    d.getFullYear(),
    String(d.getMonth() + 1).padStart(2, "0"),
    String(d.getDate()).padStart(2, "0"),
  ].join("-")
}

export default function VehicleCalendar({
  vehicleId,
}: {
  vehicleId: number
}) {
  const [blocks, setBlocks] = useState<Block[]>([])
  const [month, setMonth] = useState(() => {
    const d = new Date()
    return new Date(d.getFullYear(), d.getMonth(), 1)
  })
  const [start, setStart] = useState("")
  const [end, setEnd] = useState("")
  const [reason, setReason] = useState("")
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState("")
  const [message, setMessage] = useState("")

  const base = `/rental/owner/vehicles/data/${vehicleId}/calendar`
  const today = localDate(new Date())

  const refresh = useCallback(async () => {
    const response = await http.get<{ data: Block[] }>(base)
    setBlocks(response.data.data || [])
  }, [base])

  useEffect(() => {
    let active = true
    setLoading(true)
    http.get<{ data: Block[] }>(base)
      .then(response => {
        if (active) setBlocks(response.data.data || [])
      })
      .catch(e => {
        if (active) setError(errorText(e))
      })
      .finally(() => {
        if (active) setLoading(false)
      })
    return () => { active = false }
  }, [base])

  const year = month.getFullYear()
  const monthNumber = month.getMonth()
  const offset = month.getDay()
  const days = new Date(year, monthNumber + 1, 0).getDate()

  const choose = (date: string) => {
    if (date < today || busy) return
    if (!start || end || date < start) {
      setStart(date)
      setEnd("")
    } else {
      setEnd(date)
    }
  }

  const save = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (busy) return
    if (!start || !end || end < start) {
      setError("Select a valid start and end date.")
      return
    }
    setBusy(true)
    setError("")
    setMessage("")
    try {
      await http.post(base, {
        start_date: start,
        end_date: end,
        reason: reason.trim() || null,
      })
      await refresh()
      setStart("")
      setEnd("")
      setReason("")
      setMessage("Dates blocked successfully.")
    } catch (e) {
      setError(errorText(e))
    } finally {
      setBusy(false)
    }
  }

  const remove = async (block: Block) => {
    if (busy || !window.confirm(
      `Unblock ${block.start_date} through ${block.end_date}?`
    )) return
    setBusy(true)
    setError("")
    setMessage("")
    try {
      await http.delete(`${base}/${block.id}`)
      await refresh()
      setMessage("Dates unblocked successfully.")
    } catch (e) {
      setError(errorText(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="space-y-4 rounded-xl border p-4">
      <h4 className="text-lg font-semibold">Availability Calendar</h4>
      <p className="text-sm text-muted-foreground">
        Block dates when your vehicle is unavailable.
        Rental bookings remain disabled.
      </p>

      {error && <p role="alert" className="text-red-600">{error}</p>}
      {message && <p role="status" className="text-green-600">{message}</p>}

      <div className="flex items-center justify-between gap-2">
        <button type="button" className="rounded-lg border px-3 py-2"
          onClick={() => setMonth(new Date(year, monthNumber - 1, 1))}>
          Previous
        </button>
        <strong>
          {month.toLocaleDateString("en-US", {
            month: "long", year: "numeric",
          })}
        </strong>
        <button type="button" className="rounded-lg border px-3 py-2"
          onClick={() => setMonth(new Date(year, monthNumber + 1, 1))}>
          Next
        </button>
      </div>

      <div className="grid grid-cols-7 gap-1 text-center text-xs">
        {["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"].map(d => (
          <div key={d} className="p-2 font-semibold">{d}</div>
        ))}
        {Array.from({ length: offset }, (_, i) => (
          <div key={`empty-${i}`} />
        ))}
        {Array.from({ length: days }, (_, i) => {
          const date = localDate(new Date(year, monthNumber, i + 1))
          const blocked = blocks.some(
            b => b.start_date <= date && b.end_date >= date
          )
          const selected = start && (
            end
              ? date >= start && date <= end
              : date === start
          )
          return (
            <button key={date} type="button"
              disabled={date < today || busy || loading}
              onClick={() => choose(date)}
              aria-pressed={Boolean(selected)}
              title={blocked ? "Blocked" : date}
              className={`rounded-lg border p-2 disabled:opacity-40 ${
                selected
                  ? "ring-2 ring-primary"
                  : blocked
                    ? "bg-red-100 text-red-900"
                    : "hover:bg-muted"
              }`}>
              {i + 1}
            </button>
          )
        })}
      </div>

      <p className="text-xs text-muted-foreground">
        Red dates are blocked. Select two dates to choose a period.
      </p>

      <form onSubmit={save} className="space-y-3 border-t pt-4">
        <h5 className="font-medium">Block a period</h5>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="block space-y-1 text-sm">
            <span>Start date</span>
            <input type="date" required min={today}
              value={start}
              onChange={e => {
                setStart(e.target.value)
                setEnd("")
              }}
              className="w-full rounded-lg border bg-background p-2" />
          </label>
          <label className="block space-y-1 text-sm">
            <span>End date</span>
            <input type="date" required min={start || today}
              value={end}
              onChange={e => setEnd(e.target.value)}
              className="w-full rounded-lg border bg-background p-2" />
          </label>
        </div>
        <label className="block space-y-1 text-sm">
          <span>Reason (optional)</span>
          <input maxLength={255} value={reason}
            onChange={e => setReason(e.target.value)}
            placeholder="Maintenance, personal use..."
            className="w-full rounded-lg border bg-background p-2" />
        </label>
        <button type="submit"
          disabled={busy || loading}
          className="rounded-lg bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50">
          {busy ? "Saving..." : "Block Dates"}
        </button>
      </form>

      <div className="space-y-2 border-t pt-4">
        <h5 className="font-medium">
          Blocked periods ({blocks.length})
        </h5>
        {loading ? (
          <p>Loading calendar...</p>
        ) : blocks.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            No blocked periods.
          </p>
        ) : blocks.map(block => (
          <div key={block.id}
            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3">
            <div className="text-sm">
              <strong>{block.start_date} — {block.end_date}</strong>
              {block.reason && <p>{block.reason}</p>}
            </div>
            <button type="button" disabled={busy}
              onClick={() => void remove(block)}
              className="rounded-lg border px-3 py-2 text-red-600 disabled:opacity-50">
              Unblock
            </button>
          </div>
        ))}
      </div>
    </section>
  )
}
