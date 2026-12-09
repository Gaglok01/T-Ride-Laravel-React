import React, { useEffect, useState } from "react";
import { AdminLayout } from "@/layouts/admin-layout";
import axiosInstance from "@/lib/axios";

// V2-C9 STAFF ACTIONS

type StaffRole = { id: number; name: string };

type Staff = {
  id: number;
  name: string;
  email: string;
  phone_number?: string | null;
  status?: string | null;
  roles?: StaffRole[];
};

type StaffForm = {
  name: string;
  email: string;
  phone_number: string;
  role: string;
  password: string;
  password_confirmation: string;
};

const emptyForm: StaffForm = {
  name: "",
  email: "",
  phone_number: "",
  role: "",
  password: "",
  password_confirmation: "",
};

const fieldClass =
  "w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-gray-900";

const buttonClass =
  "rounded-lg border px-3 py-2 text-sm font-medium disabled:opacity-50";

function errorMessage(error: any): string {
  const errors = error?.response?.data?.errors;
  const first = errors ? Object.values(errors).flat()[0] : null;
  return String(first ?? error?.response?.data?.message ?? "Operation failed.");
}

export default function StaffManagement() {
  const [staff, setStaff] = useState<Staff[]>([]);
  const [roles, setRoles] = useState<StaffRole[]>([]);
  const [myId, setMyId] = useState<number | null>(null);
  const [authorized, setAuthorized] = useState(false);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [mode, setMode] = useState<"create" | "edit" | "reset" | null>(null);
  const [selected, setSelected] = useState<Staff | null>(null);
  const [form, setForm] = useState<StaffForm>({ ...emptyForm });
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [pageNumber, setPageNumber] = useState(1);
  const [lastPage, setLastPage] = useState(1);

  async function refresh(pageToLoad = pageNumber) {
    setLoading(true);
    try {
      const identity = await axiosInstance.get("/admin/me");
      if (identity.data?.is_super_admin !== true) {
        setAuthorized(false);
        setError("Super Admin access required.");
        return;
      }

      setAuthorized(true);
      setMyId(Number(identity.data.id));

      const [staffResponse, rolesResponse] = await Promise.all([
        axiosInstance.get("/admin/staff", {
          params: { page: pageToLoad },
        }),
        axiosInstance.get("/admin/staff/roles"),
      ]);

      setStaff(staffResponse.data?.data ?? []);
      setRoles(rolesResponse.data ?? []);
      setPageNumber(staffResponse.data?.current_page ?? pageToLoad);
      setLastPage(staffResponse.data?.last_page ?? 1);
    } catch (e: any) {
      setError(errorMessage(e));
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void refresh(1);
  }, []);

  function closeForm() {
    setMode(null);
    setSelected(null);
    setForm({ ...emptyForm });
  }

  function openCreate() {
    setError("");
    setSuccess("");
    setSelected(null);
    setForm({ ...emptyForm });
    setMode("create");
  }

  function openEdit(member: Staff) {
    setError("");
    setSuccess("");
    setSelected(member);
    setForm({
      ...emptyForm,
      name: member.name,
      email: member.email,
      phone_number: member.phone_number ?? "",
      role: member.roles?.find((r) =>
        roles.some((allowed) => allowed.name === r.name)
      )?.name ?? "",
    });
    setMode("edit");
  }

  function openReset(member: Staff) {
    setError("");
    setSuccess("");
    setSelected(member);
    setForm({ ...emptyForm });
    setMode("reset");
  }

  async function submitForm(event: React.FormEvent) {
    event.preventDefault();
    if (busy || !authorized) return;

    setBusy(true);
    setError("");
    setSuccess("");

    try {
      if (mode === "create") {
        await axiosInstance.post("/admin/staff", form);
        setSuccess("Staff account created.");
      } else if (mode === "edit" && selected) {
        await axiosInstance.put(`/admin/staff/${selected.id}`, {
          name: form.name,
          email: form.email,
          phone_number: form.phone_number,
          role: form.role,
        });
        setSuccess("Staff account updated.");
      } else if (mode === "reset" && selected) {
        await axiosInstance.post(
          `/admin/staff/${selected.id}/temporary-password`,
          {
            password: form.password,
            password_confirmation: form.password_confirmation,
          }
        );
        setSuccess("Temporary password updated. Existing API tokens revoked.");
      } else {
        return;
      }

      closeForm();
      await refresh(mode === "create" ? 1 : pageNumber);
    } catch (e: any) {
      setError(errorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  async function changeStatus(member: Staff) {
    if (busy || !authorized) return;

    const nextStatus =
      member.status === "active" ? "suspended" : "active";

    if (!window.confirm(
      `${nextStatus === "suspended" ? "Suspend" : "Reactivate"} ${member.name}?`
    )) return;

    setBusy(true);
    setError("");
    setSuccess("");

    try {
      await axiosInstance.patch(
        `/admin/staff/${member.id}/status`,
        { status: nextStatus }
      );
      setSuccess(`Staff status changed to ${nextStatus}.`);
      await refresh(pageNumber);
    } catch (e: any) {
      setError(errorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  function editable(member: Staff) {
    return member.id !== myId &&
      !member.roles?.some((r) => r.name === "super_admin");
  }

  return (
    <AdminLayout>
      <div className="space-y-6 p-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold">Staff Management</h1>
            <p className="text-sm text-gray-500">
              Manage internal employees, roles and account security.
            </p>
          </div>
          {authorized && (
            <button
              type="button"
              onClick={openCreate}
              className="rounded-lg bg-amber-500 px-4 py-2 font-semibold text-black"
            >
              + Add Staff
            </button>
          )}
        </div>

        {error && (
          <div role="alert" className="rounded-lg border border-red-300 p-3 text-red-700">
            {error}
          </div>
        )}

        {success && (
          <div role="status" className="rounded-lg border border-green-300 p-3 text-green-700">
            {success}
          </div>
        )}

        {authorized && mode && (
          <form
            onSubmit={submitForm}
            className="space-y-4 rounded-xl border p-5"
          >
            <div className="flex items-center justify-between">
              <h2 className="text-lg font-semibold">
                {mode === "create" ? "Create Staff" :
                  mode === "edit" ? `Edit ${selected?.name}` :
                  `Reset Password — ${selected?.name}`}
              </h2>
              <button type="button" onClick={closeForm} className={buttonClass}>
                Cancel
              </button>
            </div>

            {mode !== "reset" && (
              <div className="grid gap-4 md:grid-cols-2">
                {([
                  ["name", "Full name", "text"],
                  ["email", "Email", "email"],
                  ["phone_number", "Phone (optional)", "tel"],
                ] as const).map(([key, label, type]) => (
                  <label key={key} className="space-y-1">
                    <span className="block text-sm">{label}</span>
                    <input
                      type={type}
                      className={fieldClass}
                      required={key !== "phone_number"}
                      value={form[key]}
                      onChange={(e) => setForm((prev) => ({
                        ...prev, [key]: e.target.value
                      }))}
                    />
                  </label>
                ))}
                <label className="space-y-1">
                  <span className="block text-sm">Staff role</span>
                  <select
                    required
                    className={fieldClass}
                    value={form.role}
                    onChange={(e) => setForm((prev) => ({
                      ...prev, role: e.target.value
                    }))}
                  >
                    <option value="">Select role</option>
                    {roles.map((role) => (
                      <option key={role.id} value={role.name}>
                        {role.name.replace(/_/g, " ")}
                      </option>
                    ))}
                  </select>
                </label>
              </div>
            )}

            {(mode === "create" || mode === "reset") && (
              <div className="grid gap-4 md:grid-cols-2">
                {([
                  ["password", "Temporary password"],
                  ["password_confirmation", "Confirm password"],
                ] as const).map(([key, label]) => (
                  <label key={key} className="space-y-1">
                    <span className="block text-sm">{label}</span>
                    <input
                      type="password"
                      autoComplete="new-password"
                      minLength={12}
                      required
                      className={fieldClass}
                      value={form[key]}
                      onChange={(e) => setForm((prev) => ({
                        ...prev, [key]: e.target.value
                      }))}
                    />
                  </label>
                ))}
              </div>
            )}

            <button
              type="submit"
              disabled={busy}
              className="rounded-lg bg-amber-500 px-5 py-2 font-semibold text-black disabled:opacity-50"
            >
              {busy ? "Saving..." : "Save"}
            </button>
          </form>
        )}

        {loading ? (
          <p>Loading staff...</p>
        ) : authorized ? (
          <>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <thead className="bg-gray-100 text-gray-900">
                  <tr>
                    <th className="p-3">Name</th>
                    <th className="p-3">Email</th>
                    <th className="p-3">Role</th>
                    <th className="p-3">Status</th>
                    <th className="p-3">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {staff.map((member) => (
                    <tr key={member.id} className="border-t">
                      <td className="p-3">{member.name}</td>
                      <td className="p-3">{member.email}</td>
                      <td className="p-3">
                        {member.roles?.map((r) => r.name).join(", ") || "—"}
                      </td>
                      <td className="p-3">{member.status ?? "—"}</td>
                      <td className="p-3">
                        {editable(member) ? (
                          <div className="flex flex-wrap gap-2">
                            <button
                              type="button"
                              disabled={busy}
                              className={buttonClass}
                              onClick={() => openEdit(member)}
                            >
                              Edit / Role
                            </button>
                            <button
                              type="button"
                              disabled={busy}
                              className={buttonClass}
                              onClick={() => openReset(member)}
                            >
                              Reset Password
                            </button>
                            <button
                              type="button"
                              disabled={busy}
                              className={buttonClass}
                              onClick={() => void changeStatus(member)}
                            >
                              {member.status === "active"
                                ? "Suspend" : "Reactivate"}
                            </button>
                          </div>
                        ) : (
                          <span className="text-gray-500">Protected</span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
              {staff.length === 0 && (
                <p className="p-5 text-gray-500">No staff accounts found.</p>
              )}
            </div>

            <div className="flex items-center justify-between">
              <span className="text-sm text-gray-500">
                Page {pageNumber} of {lastPage}
              </span>
              <div className="flex gap-2">
                <button
                  type="button"
                  className={buttonClass}
                  disabled={loading || pageNumber <= 1}
                  onClick={() => void refresh(pageNumber - 1)}
                >
                  Previous
                </button>
                <button
                  type="button"
                  className={buttonClass}
                  disabled={loading || pageNumber >= lastPage}
                  onClick={() => void refresh(pageNumber + 1)}
                >
                  Next
                </button>
              </div>
            </div>
          </>
        ) : null}
      </div>
    </AdminLayout>
  );
}
