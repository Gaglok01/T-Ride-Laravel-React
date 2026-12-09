import { useForm } from "@inertiajs/react"
import {
  Activity,
  Ban,
  Bell,
  Building2,
  CreditCard,
  Globe,
  KeyRound,
  MapPin,
  Settings,
  Shield,
} from "lucide-react"

import { AdminLayout } from "@/layouts/admin-layout"

type OtpSettings = {
  static_otp_enabled: boolean
  static_otp_code: string
}

type Props = {
  otpSettings: OtpSettings
}

export default function SettingsPage({
  otpSettings,
}: Props) {
  const form = useForm({
    static_otp_enabled:
      otpSettings?.static_otp_enabled ?? true,
    static_otp_code:
      otpSettings?.static_otp_code ?? "1234",
  })

  const saveOtpSettings = () => {
    form.post("/admin/settings/otp", {
      preserveScroll: true,
    })
  }

  return (
    <AdminLayout>
      <div className="space-y-6 p-6">

        <div>
          <h1 className="text-2xl font-bold">
            Settings
          </h1>

          <p className="text-sm text-muted-foreground">
            Platform configuration and operational controls.
          </p>
        </div>

        <div className="rounded-2xl border bg-card p-5 shadow-sm">

          <div className="flex items-start justify-between gap-4">

            <div className="flex gap-3">
              <div className="rounded-xl bg-muted p-2.5">
                <KeyRound className="h-5 w-5" />
              </div>

              <div>
                <h2 className="font-semibold">
                  Authentication / OTP
                </h2>

                <p className="text-sm text-muted-foreground">
                  Switch between testing OTP and real production delivery.
                </p>
              </div>
            </div>

            <button
              type="button"
              onClick={() =>
                form.setData(
                  "static_otp_enabled",
                  !form.data.static_otp_enabled,
                )
              }
              className={`relative h-7 w-12 rounded-full transition ${
                form.data.static_otp_enabled
                  ? "bg-amber-400"
                  : "bg-slate-300"
              }`}
              aria-pressed={form.data.static_otp_enabled}
            >
              <span
                className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all ${
                  form.data.static_otp_enabled
                    ? "left-6"
                    : "left-1"
                }`}
              />
            </button>

          </div>

          <div className="mt-5 grid gap-4 md:grid-cols-[1fr_auto] md:items-end">

            <div>
              <label className="mb-1 block text-sm font-medium">
                Static OTP code
              </label>

              <input
                value={form.data.static_otp_code}
                onChange={(event) =>
                  form.setData(
                    "static_otp_code",
                    event.target.value
                      .replace(/\D/g, "")
                      .slice(0, 10),
                  )
                }
                disabled={!form.data.static_otp_enabled}
                inputMode="numeric"
                className="w-full rounded-xl border bg-background px-3 py-2 disabled:opacity-50"
              />

              <p className="mt-2 text-xs text-muted-foreground">
                When enabled, T-Ride uses this code for registration
                verification and skips external OTP delivery. When disabled,
                a real OTP is sent using SMS, email, or WhatsApp.
              </p>
            </div>

            <button
              type="button"
              onClick={saveOtpSettings}
              disabled={form.processing}
              className="rounded-xl bg-black px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50"
            >
              {form.processing
                ? "Saving..."
                : "Save OTP settings"}
            </button>

          </div>

          <div
            className={`mt-4 rounded-xl px-4 py-3 text-sm ${
              form.data.static_otp_enabled
                ? "bg-amber-50 text-amber-900"
                : "bg-emerald-50 text-emerald-900"
            }`}
          >
            {form.data.static_otp_enabled
              ? `Testing mode active — OTP ${form.data.static_otp_code}`
              : "Production mode active — real OTP delivery"}
          </div>

          {form.errors.static_otp_code && (
            <p className="mt-2 text-sm text-red-600">
              {form.errors.static_otp_code}
            </p>
          )}

        </div>

        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">

          <SettingCard
            icon={<Settings />}
            title="General"
            description="Basic platform settings"
          />

          <SettingCard
            icon={<Ban />}
            title="Cancellation Policy"
            description="Fees, grace periods, no-show and driver compensation"
            href="/admin/settings/cancellation-policy"
          />

          <SettingCard
            icon={<Settings />}
            title="Wait Rules"
            description="Free pickup time, billable waiting limit and rate per minute"
            href="/admin/wait-rules"
          />

          <SettingCard
            icon={<Shield />}
            title="Users & Roles"
            description="Admin permissions"
          />

          <SettingCard
            icon={<Bell />}
            title="Notifications"
            description="SMS, Push, Email settings"
          />

          <SettingCard
            icon={<CreditCard />}
            title="Payments"
            description="Payment gateway config"
          />

          <SettingCard
            icon={<MapPin />}
            title="Maps & Location"
            description="Map provider settings"
          />

          <SettingCard
            icon={<Globe />}
            title="Languages"
            description="Multi-language support"
          />

          <SettingCard
            icon={<Building2 />}
            title="Cities"
            description="Service area management"
          />

          <SettingCard
            icon={<Activity />}
            title="Integrations"
            description="Third-party services"
          />

        </div>

      </div>
    </AdminLayout>
  )
}

function SettingCard({
  icon,
  title,
  description,
  href,
}: {
  icon: React.ReactNode
  title: string
  description: string
  href?: string
}) {
  const content = (
    <div className="rounded-2xl border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="mb-3 h-5 w-5">
        {icon}
      </div>

      <div className="font-semibold">
        {title}
      </div>

      <div className="mt-1 text-sm text-muted-foreground">
        {description}
      </div>
    </div>
  )

  if (href) {
    return (
      <a
        href={href}
        className="block"
      >
        {content}
      </a>
    )
  }

  return content
}
