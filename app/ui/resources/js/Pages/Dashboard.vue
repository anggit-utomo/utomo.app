<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import OneTimeCredentialModal from '../Components/OneTimeCredentialModal.vue'
import StatusBadge from '../Components/StatusBadge.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning'
  description: string
}

interface Founding50Info {
  slot_number: number
  status: string
  benefit_started_at: string | null
  benefit_expires_at: string | null
  badge: BadgeMeta
}

interface DatabaseItem {
  id: string
  logical_name: string
  generation: number
  status: string
  activated: boolean
  badge: BadgeMeta
}

interface AuditItem {
  id: string
  action: string
  target_type: string
  outcome: string
  created_at: string
}

interface CredentialPayload {
  revealOnce: true
  databaseResourceId: string
  version: number
  oneTimePassword: string
  notice: string
}

const props = withDefaults(
  defineProps<{
    emailVerified?: boolean
    founding50: Founding50Info | null
    databases: DatabaseItem[]
    auditEvents: AuditItem[]
    initialCredential?: CredentialPayload | null
  }>(),
  {
    emailVerified: false,
    initialCredential: null,
  },
)

const logicalName = ref('')
const feedback = ref<string | null>(null)
const activeCredential = ref<CredentialPayload | null>(props.initialCredential ?? null)

const dismissCredential = (): void => {
  activeCredential.value = null
}

const logout = (): void => {
  router.post('/logout')
}

const claimFounding50 = async (): Promise<void> => {
  const res = await fetch('/founding50/claim', { method: 'POST', headers: { Accept: 'application/json' } })
  const data = (await res.json()) as { error?: string; slot_number?: number }
  feedback.value = res.ok ? `Claimed Founding 50 slot #${data.slot_number}.` : (data.error ?? 'Unable to claim slot.')
  if (res.ok) router.reload()
}

const provisionDatabase = async (): Promise<void> => {
  if (!logicalName.value.trim()) return
  const key = `ui-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
  const res = await fetch('/databases', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'Idempotency-Key': key,
    },
    body: JSON.stringify({ logicalName: logicalName.value.trim() }),
  })
  const data = (await res.json()) as { error?: string; status?: string }
  feedback.value = res.ok ? `Request accepted (${data.status ?? 'accepted'}).` : (data.error ?? 'Unable to provision.')
  if (res.ok) {
    logicalName.value = ''
    router.reload()
  }
}

const rotateCredential = async (db: DatabaseItem): Promise<void> => {
  const res = await fetch(`/databases/${db.id}/rotate`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ generation: db.generation }),
  })
  if (res.ok) {
    activeCredential.value = (await res.json()) as CredentialPayload
    router.reload()
  }
}

const revokeCredential = async (db: DatabaseItem): Promise<void> => {
  const res = await fetch(`/databases/${db.id}/revoke`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ generation: db.generation }),
  })
  if (res.ok) {
    feedback.value = `Credentials revoked for ${db.logical_name}.`
    router.reload()
  }
}
</script>

<template>
  <main class="min-h-screen bg-[#F5F5F5] p-6">
    <div class="mx-auto max-w-5xl space-y-6">
      <header class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl text-[#111111]">utomo.app</h1>
          <p class="text-sm text-[#525252]">Control Plane — PostgreSQL 16</p>
        </div>
        <button type="button" class="vega-btn-secondary text-sm" @click="logout">
          Sign out
        </button>
      </header>

      <!-- Unverified Email Banner -->
      <section v-if="!props.emailVerified" role="status" class="vega-surface border-[#FDE68A] bg-[#FFFBEB] p-4">
        <p class="text-sm text-[#92400E]">
          Email unverified. Verify your email address via the link sent to your inbox before claiming a Founding 50 slot.
        </p>
      </section>

      <p v-if="feedback" role="status" class="vega-surface p-3 text-sm text-[#111111]">
        {{ feedback }}
      </p>

      <!-- Founding 50 Banner -->
      <section v-if="props.founding50" class="vega-surface flex flex-wrap items-center justify-between gap-4 p-5">
        <div>
          <div class="flex items-center gap-2">
            <h2 class="text-base text-[#111111]">Founding 50 · Slot #{{ props.founding50.slot_number }}</h2>
            <StatusBadge :badge="props.founding50.badge" />
          </div>
          <p class="mt-1 text-sm text-[#525252]">
            6 free Pro months start only on your first verified usable database resource. No automatic paid conversion.
          </p>
        </div>
      </section>
      <section v-else class="vega-surface flex flex-wrap items-center justify-between gap-4 p-5">
        <div>
          <h2 class="text-base text-[#111111]">Founding 50</h2>
          <p class="mt-1 text-sm text-[#525252]">
            Claim one reserved slot (6 free Pro months starting on your first verified usable database).
          </p>
        </div>
        <button
          type="button"
          class="vega-btn-primary text-sm"
          :disabled="!props.emailVerified"
          @click="claimFounding50"
        >
          Claim Founding 50 slot
        </button>
      </section>

      <!-- Provision Database Form -->
      <section class="vega-surface p-5">
        <h2 class="text-base text-[#111111]">Provision PostgreSQL database</h2>
        <p class="mt-1 text-sm text-[#525252]">
          Requests are accepted asynchronously (202 Accepted) with Idempotency-Key protection.
        </p>
        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="provisionDatabase">
          <div class="min-w-[240px] flex-1">
            <label for="logical-name" class="block text-sm text-[#111111]">Logical name</label>
            <input
              id="logical-name"
              v-model="logicalName"
              type="text"
              required
              placeholder="app-db"
              class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-[#FFFFFF] px-3 py-2 text-sm text-[#111111]"
            />
          </div>
          <button type="submit" class="vega-btn-primary text-sm">
            Create database
          </button>
        </form>
      </section>

      <!-- Database Resources Table -->
      <section class="vega-surface p-5">
        <h2 class="text-base text-[#111111]">Databases</h2>
        <div class="mt-4 overflow-x-auto">
          <table class="w-full border-collapse text-left text-sm">
            <thead>
              <tr class="border-b border-[#E5E5E5] text-[#525252]">
                <th class="py-2 pr-4 font-normal">Name</th>
                <th class="py-2 pr-4 font-normal">Generation</th>
                <th class="py-2 pr-4 font-normal">Status</th>
                <th class="py-2 pr-4 font-normal">Activation</th>
                <th class="py-2 font-normal">Credentials</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="db in props.databases" :key="db.id" class="border-b border-[#E5E5E5] last:border-b-0">
                <td class="py-3 pr-4 text-[#111111]">{{ db.logical_name }}</td>
                <td class="py-3 pr-4 text-[#525252]">g{{ db.generation }}</td>
                <td class="py-3 pr-4">
                  <StatusBadge :badge="db.badge" />
                </td>
                <td class="py-3 pr-4">
                  <StatusBadge
                    :badge="
                      db.activated
                        ? { key: 'activated', label: 'Activated', tone: 'positive', description: 'External connection observed.' }
                        : { key: 'pending', label: 'Pending', tone: 'neutral', description: 'Awaiting first external connection.' }
                    "
                  />
                </td>
                <td class="py-3">
                  <div class="flex gap-2">
                    <button type="button" class="vega-btn-secondary px-2.5 py-1 text-xs" @click="rotateCredential(db)">
                      Rotate
                    </button>
                    <button type="button" class="vega-btn-secondary px-2.5 py-1 text-xs" @click="revokeCredential(db)">
                      Revoke
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="props.databases.length === 0">
                <td colspan="5" class="py-6 text-center text-[#525252]">No databases provisioned yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Redacted Audit Events -->
      <section class="vega-surface p-5">
        <h2 class="text-base text-[#111111]">Redacted audit events</h2>
        <p class="mt-1 text-sm text-[#525252]">
          Append-only record of control-plane events. Passwords, SQL, and row data are never stored.
        </p>
        <div class="mt-4 overflow-x-auto">
          <table class="w-full border-collapse text-left text-sm">
            <thead>
              <tr class="border-b border-[#E5E5E5] text-[#525252]">
                <th class="py-2 pr-4 font-normal">Action</th>
                <th class="py-2 pr-4 font-normal">Target</th>
                <th class="py-2 pr-4 font-normal">Outcome</th>
                <th class="py-2 font-normal">Timestamp</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="event in props.auditEvents" :key="event.id" class="border-b border-[#E5E5E5] last:border-b-0">
                <td class="py-2.5 pr-4 text-[#111111]">{{ event.action }}</td>
                <td class="py-2.5 pr-4 text-[#525252]">{{ event.target_type }}</td>
                <td class="py-2.5 pr-4 text-[#525252]">{{ event.outcome }}</td>
                <td class="py-2.5 text-[#525252]">{{ event.created_at }}</td>
              </tr>
              <tr v-if="props.auditEvents.length === 0">
                <td colspan="4" class="py-6 text-center text-[#525252]">No audit events recorded yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="dismissCredential" />
  </main>
</template>
