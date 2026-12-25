<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { csrfHeaders } from '@/lib/csrf'
import { Alert, AlertDescription } from '@/components/ui/alert'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { formatPlanLabel } from '@/lib/plan'
import OneTimeCredentialModal from '../Components/OneTimeCredentialModal.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import AppLayout from '../Layouts/AppLayout.vue'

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
const revokeTarget = ref<DatabaseItem | null>(null)
const revokeDialogOpen = ref(false)

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))

const dismissCredential = (): void => {
  activeCredential.value = null
}

const claimFounding50 = async (): Promise<void> => {
  const res = await fetch('/founding50/claim', {
    method: 'POST',
    headers: csrfHeaders({ Accept: 'application/json' }),
  })
  const data = (await res.json()) as { error?: string; slot_number?: number }
  feedback.value = res.ok ? `Claimed Founding 50 slot #${data.slot_number}.` : (data.error ?? 'Unable to claim slot.')
  if (res.ok) router.reload()
}

const provisionDatabase = async (): Promise<void> => {
  if (!logicalName.value.trim()) return
  const key = `ui-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
  const res = await fetch('/databases', {
    method: 'POST',
    headers: csrfHeaders({
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'Idempotency-Key': key,
    }),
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
    headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
    body: JSON.stringify({ generation: db.generation }),
  })
  if (res.ok) {
    activeCredential.value = (await res.json()) as CredentialPayload
    router.reload()
  }
}

const requestRevokeCredential = (db: DatabaseItem): void => {
  revokeTarget.value = db
  revokeDialogOpen.value = true
}

const confirmRevokeCredential = async (): Promise<void> => {
  const db = revokeTarget.value
  if (!db) return
  const res = await fetch(`/databases/${db.id}/revoke`, {
    method: 'POST',
    headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
    body: JSON.stringify({ generation: db.generation }),
  })
  revokeDialogOpen.value = false
  revokeTarget.value = null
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
      <Alert v-if="!props.emailVerified">
        <AlertDescription>
          Email unverified. Verify your email address via the link sent to your inbox before claiming a Founding 50 slot.
        </AlertDescription>
      </Alert>

      <Alert v-if="feedback">
        <AlertDescription>{{ feedback }}</AlertDescription>
      </Alert>

      <!-- Founding 50 Banner -->
      <Card v-if="props.founding50">
        <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2">
              <CardTitle class="text-base">Founding 50 · Slot #{{ props.founding50.slot_number }}</CardTitle>
              <StatusBadge :badge="props.founding50.badge" />
            </div>
            <CardDescription>
              6 free Pro months start only on your first verified usable database resource. No automatic paid conversion.
            </CardDescription>
          </div>
        </CardHeader>
      </Card>
      <Card v-else>
        <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <CardTitle class="text-base">Founding 50</CardTitle>
            <CardDescription>
              Claim one reserved slot (6 free Pro months starting on your first verified usable database).
            </CardDescription>
          </div>
          <Button variant="outline" :disabled="!props.emailVerified" @click="claimFounding50">
            Claim Founding 50 slot
          </Button>
        </CardHeader>
      </Card>

      <!-- Provision Database Form -->
      <Card>
        <CardHeader>
          <CardTitle class="text-base">Provision PostgreSQL database</CardTitle>
          <CardDescription>
            Requests are accepted asynchronously (202 Accepted) with Idempotency-Key protection.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form class="flex flex-wrap items-end gap-3" @submit.prevent="provisionDatabase">
            <div class="flex min-w-[240px] flex-1 flex-col gap-1.5">
              <Label for="logical-name">Logical name</Label>
              <Input id="logical-name" v-model="logicalName" type="text" required placeholder="app-db" />
            </div>
            <Button type="submit">Create database</Button>
          </form>
        </CardContent>
      </Card>

      <!-- Database Resources Table -->
      <Card id="databases">
        <CardHeader>
          <CardTitle class="text-base">Databases</CardTitle>
        </CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Name</TableHead>
                <TableHead>Generation</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Activation</TableHead>
                <TableHead>Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="db in props.databases" :key="db.id">
                <TableCell class="font-mono text-xs">{{ db.logical_name }}</TableCell>
                <TableCell class="tabular-nums text-muted-foreground">g{{ db.generation }}</TableCell>
                <TableCell>
                  <StatusBadge :badge="db.badge" />
                </TableCell>
                <TableCell>
                  <StatusBadge
                    :badge="
                      db.activated
                        ? { key: 'activated', label: 'Activated', tone: 'positive', description: 'External connection observed.' }
                        : { key: 'pending', label: 'Pending', tone: 'neutral', description: 'Awaiting first external connection.' }
                    "
                  />
                </TableCell>
                <TableCell>
                  <div class="flex flex-wrap items-center gap-2">
                    <Button v-if="db.status === 'ready'" as-child variant="outline" size="sm">
                      <Link :href="`/databases/${db.id}/studio`">Open Studio</Link>
                    </Button>
                    <Button variant="outline" size="sm" @click="rotateCredential(db)">
                      Rotate
                    </Button>
                    <Button variant="destructive" size="sm" @click="requestRevokeCredential(db)">
                      Revoke
                    </Button>
                  </div>
                </TableCell>
              </TableRow>
              <TableRow v-if="props.databases.length === 0">
                <TableCell colspan="5" class="py-6 text-center text-muted-foreground">
                  No databases provisioned yet.
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      <!-- Redacted Audit Events -->
      <Card id="activity">
        <CardHeader>
          <CardTitle class="text-base">Redacted audit events</CardTitle>
          <CardDescription>
            Append-only record of control-plane events. Passwords, SQL, and row data are never stored.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Action</TableHead>
                <TableHead>Target</TableHead>
                <TableHead>Outcome</TableHead>
                <TableHead>Timestamp</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="event in props.auditEvents" :key="event.id">
                <TableCell class="font-mono text-xs">{{ event.action }}</TableCell>
                <TableCell class="text-muted-foreground">{{ event.target_type }}</TableCell>
                <TableCell class="text-muted-foreground">{{ event.outcome }}</TableCell>
                <TableCell class="tabular-nums text-muted-foreground">{{ event.created_at }}</TableCell>
              </TableRow>
              <TableRow v-if="props.auditEvents.length === 0">
                <TableCell colspan="4" class="py-6 text-center text-muted-foreground">
                  No audit events recorded yet.
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </div>

    <AlertDialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
      <AlertDialogContent v-if="revokeTarget">
        <AlertDialogHeader>
          <AlertDialogTitle>Revoke credentials for {{ revokeTarget.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This terminates active connections and disables login for generation {{ revokeTarget.generation }}.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel @click="revokeDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" @click="confirmRevokeCredential">
            Revoke credentials
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="dismissCredential" />
  </AppLayout>
</template>
