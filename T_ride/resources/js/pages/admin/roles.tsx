import { useEffect, useState } from "react";
import { Head } from "@inertiajs/react";
import { AdminLayout } from "@/layouts/admin-layout";
import api from "@/lib/axios";
import axios from "axios";
import {
  Shield, Plus, Edit2, Lock, RefreshCw, Search, X
} from "lucide-react";

type Permission = {
  id: number;
  name: string;
  guard_name: string;
};

type Role = {
  id: number;
  name: string;
  guard_name: string;
  permissions: Permission[];
};

const SYSTEM_ROLES = new Set([
  "admin", "super_admin", "rider", "driver",
  "courier", "delivery", "vendor", "customer"
]);

function getError(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status;
    const data = error.response?.data;

    if (status === 401) return "Session expired. Please log in again.";
    if (status === 403) return "Laravel denied access to this operation.";

    if (status === 422) {
      return String(
        data?.message ||
        Object.values(data?.errors || {}).flat().join(" ") ||
        "Validation failed"
      );
    }

    return String(data?.message || error.message);
  }

  return error instanceof Error ? error.message : "Unexpected error";
}

export default function RolesPage() {
  const [roles, setRoles] = useState<Role[]>([]);
  const [permissions, setPermissions] = useState<Permission[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Role | null>(null);
  const [name, setName] = useState("");
  const [selected, setSelected] = useState<string[]>([]);
  const [search, setSearch] = useState("");

  async function load() {
    setLoading(true);
    setError("");

    try {
      const [rolesResponse, permissionsResponse] = await Promise.all([
        api.get<Role[]>("/admin/roles"),
        api.get<Permission[]>("/admin/permissions")
      ]);

      if (!Array.isArray(rolesResponse.data) ||
          !Array.isArray(permissionsResponse.data)) {
        throw new Error("Unexpected Laravel API response.");
      }

      setRoles(rolesResponse.data);
      setPermissions(
        permissionsResponse.data.filter(p => p.guard_name === "api")
      );
    } catch (err) {
      setError(getError(err));
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
  }, []);

  function createRole() {
    setEditing(null);
    setName("");
    setSelected([]);
    setSearch("");
    setError("");
    setNotice("");
    setModalOpen(true);
  }

  function editRole(role: Role) {
    if (role.name === "super_admin" || role.guard_name !== "api") return;

    setEditing(role);
    setName(role.name);
    setSelected(
      role.permissions
        .filter(p => p.guard_name === "api")
        .map(p => p.name)
    );
    setSearch("");
    setError("");
    setNotice("");
    setModalOpen(true);
  }

  function toggle(permission: string) {
    setSelected(current =>
      current.includes(permission)
        ? current.filter(p => p !== permission)
        : [...current, permission]
    );
  }

  async function saveRole() {
    const cleanName = name.trim();

    if (!cleanName) {
      setError("Role name is required.");
      return;
    }

    if (editing) {
      if (cleanName !== editing.name) {
        setError("Existing roles cannot be renamed.");
        return;
      }
    } else if (SYSTEM_ROLES.has(cleanName)) {
      setError("This role name is reserved.");
      return;
    }

    setSaving(true);
    setError("");

    try {
      const payload = {
        name: cleanName,
        permissions: selected
      };

      if (editing) {
        await api.put(`/admin/roles/${editing.id}`, payload);
      } else {
        await api.post("/admin/roles", payload);
      }

      setModalOpen(false);
      setNotice(editing ? "Role updated successfully." : "Role created successfully.");
      await load();
    } catch (err) {
      setError(getError(err));
    } finally {
      setSaving(false);
    }
  }

  const filtered = permissions.filter(p =>
    p.name.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <AdminLayout
      title="Roles & Permissions"
      description="Manage real Laravel roles and permissions"
      actions={
        <button
          onClick={createRole}
          className="flex items-center gap-2 bg-tride-yellow text-black px-5 py-3 rounded-xl font-semibold"
        >
          <Plus size={18} /> Add Role
        </button>
      }
    >
      <Head title="Roles & Permissions - T-RIDE" />

      <div className="flex justify-between items-center mb-5 gap-3">
        <div className="text-sm text-tride-text-muted">
          {roles.length} roles · {permissions.length} API permissions
        </div>

        <button
          onClick={() => void load()}
          disabled={loading}
          className="flex gap-2 items-center border border-tride-border px-4 py-2 rounded-lg"
        >
          <RefreshCw size={16} /> Refresh
        </button>
      </div>

      {notice && (
        <div className="mb-5 p-4 border border-green-500/30 text-green-500 rounded-xl">
          {notice}
        </div>
      )}

      {error && (
        <div className="mb-5 p-4 border border-red-500/30 text-red-500 rounded-xl">
          {error}
        </div>
      )}

      {loading ? (
        <div className="text-center p-10 text-tride-text-muted">
          Loading real Laravel roles...
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
          {roles.map(role => {
            const locked =
              role.name === "super_admin" ||
              role.guard_name !== "api";

            return (
              <div
                key={role.id}
                className="bg-tride-card border border-tride-border rounded-2xl p-6"
              >
                <div className="flex justify-between items-start gap-3">
                  <div className="flex gap-3 items-center min-w-0">
                    <div className="bg-tride-yellow/10 text-tride-yellow p-3 rounded-full">
                      <Shield size={20} />
                    </div>

                    <div className="min-w-0">
                      <h3 className="font-bold text-lg break-words">
                        {role.name.replace(/_/g, " ")}
                      </h3>

                      <p className="text-sm text-tride-text-muted">
                        {role.permissions.length} permissions · {role.guard_name}
                      </p>
                    </div>
                  </div>

                  {locked ? (
                    <Lock size={17} className="text-tride-text-muted shrink-0" />
                  ) : (
                    <button
                      onClick={() => editRole(role)}
                      title="Edit Role"
                      className="text-tride-yellow"
                    >
                      <Edit2 size={18} />
                    </button>
                  )}
                </div>

                <p className="text-xs uppercase text-tride-text-muted mt-5 mb-3">
                  Access Capabilities
                </p>

                <div className="flex flex-wrap gap-2">
                  {role.permissions.slice(0, 8).map(permission => (
                    <span
                      key={permission.id}
                      className="text-xs bg-tride-hover border border-tride-border rounded-md px-2 py-1"
                    >
                      {permission.name}
                    </span>
                  ))}

                  {role.permissions.length > 8 && (
                    <span className="text-xs px-2 py-1">
                      +{role.permissions.length - 8} more
                    </span>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {modalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 flex justify-center items-center p-4">
          <div
            role="dialog"
            aria-modal="true"
            aria-label={editing ? "Edit Role" : "Create Role"}
            className="bg-tride-card text-tride-text border border-tride-border rounded-2xl p-6 w-full max-w-2xl max-h-[90vh] overflow-y-auto"
          >
            <div className="flex justify-between items-center mb-5">
              <h2 className="text-xl font-bold">
                {editing ? "Edit Role" : "Create Role"}
              </h2>

              <button
                onClick={() => setModalOpen(false)}
                disabled={saving}
              >
                <X size={22} />
              </button>
            </div>

            {error && (
              <div className="mb-4 p-3 text-red-500 border border-red-500/30 rounded-lg">
                {error}
              </div>
            )}

            <label className="block text-sm mb-2">Role Name</label>

            <input
              value={name}
              onChange={e => setName(e.target.value)}
              readOnly={Boolean(editing)}
              className="w-full bg-tride-dark border border-tride-border rounded-lg p-3 mb-5"
              placeholder="e.g. partner_dispatcher"
            />

            <div className="flex justify-between mb-3">
              <h3 className="font-semibold">Permissions</h3>
              <span className="text-sm">{selected.length} selected</span>
            </div>

            <div className="relative mb-4">
              <Search
                size={17}
                className="absolute left-3 top-3 text-tride-text-muted"
              />

              <input
                value={search}
                onChange={e => setSearch(e.target.value)}
                placeholder="Search permissions..."
                className="w-full bg-tride-dark border border-tride-border rounded-lg py-2 pl-10 pr-3"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-72 overflow-y-auto">
              {filtered.map(permission => (
                <label
                  key={permission.id}
                  className="flex gap-3 items-center p-3 border border-tride-border rounded-lg cursor-pointer"
                >
                  <input
                    type="checkbox"
                    checked={selected.includes(permission.name)}
                    onChange={() => toggle(permission.name)}
                    className="accent-yellow-500"
                  />

                  <span className="text-sm break-all">
                    {permission.name}
                  </span>
                </label>
              ))}
            </div>

            <div className="flex justify-end gap-3 mt-6">
              <button
                onClick={() => setModalOpen(false)}
                disabled={saving}
                className="px-4 py-2 border border-tride-border rounded-lg"
              >
                Cancel
              </button>

              <button
                onClick={() => void saveRole()}
                disabled={saving}
                className="px-5 py-2 bg-tride-yellow text-black rounded-lg font-semibold disabled:opacity-50"
              >
                {saving ? "Saving..." : "Save Role"}
              </button>
            </div>
          </div>
        </div>
      )}
    </AdminLayout>
  );
}
