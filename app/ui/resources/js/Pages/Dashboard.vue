<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import AppLayout from '../Layouts/AppLayout.vue'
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

const planLabel = computed(() => (props.founding50?.status === 'active' ? 'Pro · Founding 50' : 'Free'))

const dismissCredential = (): void => {
  activeCredential.value = null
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
  <AppLayout active-nav="dashboard" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <!-- Unverified Email Banner -->
      <section v-if="!props.emailVerified" role="status" class="rounded-[8px] bg-[var(--vega-warning-bg)] p-4">
        <p class="text-[13px] text-[var(--vega-warning-fg)]">
          Email unverified. Verify your email address via the link sent to your inbox before claiming a Founding 50 slot.
        </p>
      </section>

      <p v-if="feedback" role="status" class="vega-surface p-3 text-[13px] text-[var(--foreground)]">
        {{ feedback }}
      </p>

      <!-- Founding 50 Banner -->
      <section v-if="props.founding50" class="vega-surface flex flex-wrap items-center justify-between gap-4 p-6">
        <div class="flex flex-col gap-1">
          <div class="flex items-center gap-2">
            <h2 class="text-[16px]">Founding 50 · Slot #{{ props.founding50.slot_number }}</h2>
            <StatusBadge :badge="props.founding50.badge" />
          </div>
          <p class="text-[13px] text-[var(--muted-foreground)]">
            6 free Pro months start only on your first verified usable database resource. No automatic paid conversion.
          </p>
        </div>
      </section>
      <section v-else class="vega-surface flex flex-wrap items-center justify-between gap-4 p-6">
        <div class="flex flex-col gap-1">
          <h2 class="text-[16px]">Founding 50</h2>
          <p class="text-[13px] text-[var(--muted-foreground)]">
            Claim one reserved slot (6 free Pro months starting on your first verified usable database).
          </p>
        </div>
        <button
          type="button"
          class="vega-btn-primary"
          :disabled="!props.emailVerified"
          @click="claimFounding50"
        >
          Claim Founding 50 slot
        </button>
      </section>

      <!-- Provision Database Form -->
      <section class="vega-surface flex flex-col gap-4 p-6">
        <div class="flex flex-col gap-1">
          <h2 class="text-[16px]">Provision PostgreSQL database</h2>
          <p class="text-[13px] text-[var(--muted-foreground)]">
            Requests are accepted asynchronously (202 Accepted) with Idempotency-Key protection.
          </p>
        </div>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="provisionDatabase">
          <div class="flex min-w-[240px] flex-1 flex-col gap-1.5">
            <label for="logical-name" class="text-[13px] text-[var(--foreground)]">Logical name</label>
            <input
              id="logical-name"
              v-model="logicalName"
              type="text"
              required
              placeholder="app-db"
              class="field-surface w-full rounded-[6px] px-3 py-2 text-[13px]"
            />
          </div>
          <button type="submit" class="vega-btn-primary">
            Create database
          </button>
        </form>
      </section>

      <!-- Database Resources Table -->
      <section id="databases" class="vega-surface flex flex-col gap-4 p-6">
        <h2 class="text-[16px]">Databases</h2>
        <div class="overflow-x-auto rounded-[8px] shadow-table">
          <table class="w-full border-collapse text-left text-[13px]">
            <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
              <tr>
                <th class="px-3 py-2">Name</th>
                <th class="px-3 py-2">Generation</th>
                <th class="px-3 py-2">Status</th>
                <th class="px-3 py-2">Activation</th>
                <th class="px-3 py-2">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="db in props.databases" :key="db.id" class="border-t border-[var(--border)]">
                <td class="px-3 py-3 font-mono text-[12px]">{{ db.logical_name }}</td>
                <td class="px-3 py-3 tabular-nums text-[var(--muted-foreground)]">g{{ db.generation }}</td>
                <td class="px-3 py-3">
                  <StatusBadge :badge="db.badge" />
                </td>
                <td class="px-3 py-3">
                  <StatusBadge
                    :badge="
                      db.activated
                        ? { key: 'activated', label: 'Activated', tone: 'positive', description: 'External connection observed.' }
                        : { key: 'pending', label: 'Pending', tone: 'neutral', description: 'Awaiting first external connection.' }
                    "
                  />
                </td>
                <td class="px-3 py-3">
                  <div class="flex flex-wrap items-center gap-2">
                    <Link
                      v-if="db.status === 'ready'"
                      :href="`/databases/${db.id}/studio`"
                      class="vega-btn-primary px-2.5 py-1 text-[12px]"
                    >
                      Open Studio
                    </Link>
                    <button type="button" class="vega-btn-secondary px-2.5 py-1 text-[12px]" @click="rotateCredential(db)">
                      Rotate
                    </button>
                    <button type="button" class="vega-btn-secondary px-2.5 py-1 text-[12px]" @click="revokeCredential(db)">
                      Revoke
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="props.databases.length === 0">
                <td colspan="5" class="px-3 py-6 text-center text-[var(--muted-foreground)]">No databases provisioned yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Redacted Audit Events -->
      <section id="activity" class="vega-surface flex flex-col gap-4 p-6">
        <div class="flex flex-col gap-1">
          <h2 class="text-[16px]">Redacted audit events</h2>
          <p class="text-[13px] text-[var(--muted-foreground)]">
            Append-only record of control-plane events. Passwords, SQL, and row data are never stored.
          </p>
        </div>
        <div class="overflow-x-auto rounded-[8px] shadow-table">
          <table class="w-full border-collapse text-left text-[13px]">
            <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
              <tr>
                <th class="px-3 py-2">Action</th>
                <th class="px-3 py-2">Target</th>
                <th class="px-3 py-2">Outcome</th>
                <th class="px-3 py-2">Timestamp</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="event in props.auditEvents" :key="event.id" class="border-t border-[var(--border)]">
                <td class="px-3 py-2.5 font-mono text-[12px]">{{ event.action }}</td>
                <td class="px-3 py-2.5 text-[var(--muted-foreground)]">{{ event.target_type }}</td>
                <td class="px-3 py-2.5 text-[var(--muted-foreground)]">{{ event.outcome }}</td>
                <td class="px-3 py-2.5 tabular-nums text-[var(--muted-foreground)]">{{ event.created_at }}</td>
              </tr>
              <tr v-if="props.auditEvents.length === 0">
                <td colspan="4" class="px-3 py-6 text-center text-[var(--muted-foreground)]">No audit events recorded yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="dismissCredential" />
  </AppLayout>
</template>
