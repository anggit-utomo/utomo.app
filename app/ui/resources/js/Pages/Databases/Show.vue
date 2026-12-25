<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { formatFullTimestamp, formatRelativeTimestamp, outcomeBadgeMeta } from '@/lib/format'
import { parseApiError } from '@/lib/http'
import { formatPlanLabel } from '@/lib/plan'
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
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import CopyButton from '../../Components/CopyButton.vue'
import OneTimeCredentialModal from '../../Components/OneTimeCredentialModal.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import AppLayout from '../../Layouts/AppLayout.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning' | 'destructive'
  description: string
}

interface DatabaseDetail {
  id: string
  logical_name: string
  db_name?: string
  role_name?: string
  generation: number
  status: string
  activated: boolean
  activated_at: string | null
  created_at: string
  badge: BadgeMeta
}

interface ConnectionInfo {
  host: string
  port: number
  database: string
  role: string
  sslMode: string
  maskedUri: string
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

const props = defineProps<{
  founding50: { slot_number: number; status: string } | null
  database: DatabaseDetail | null
  connection: ConnectionInfo | null
  auditEvents: AuditItem[]
}>()

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))
const studioContext = computed(() =>
  props.database
    ? {
        logicalName: props.database.logical_name,
        generation: props.database.generation,
        badge: props.database.badge,
      }
    : null,
)

const activeCredential = ref<CredentialPayload | null>(null)
const rotating = ref(false)
const revokeDialogOpen = ref(false)
const revoking = ref(false)
const suspendDialogOpen = ref(false)
const lifecycleBusy = ref(false)
const deleteDialogOpen = ref(false)
const deleteConfirmName = ref('')

const canDelete = computed(
  () => props.database !== null && deleteConfirmName.value.trim() === props.database.logical_name,
)

const rotateCredential = async (): Promise<void> => {
  if (!props.database || rotating.value) return
  rotating.value = true
  try {
    const res = await fetch(`/databases/${props.database.id}/rotate`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ generation: props.database.generation }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to rotate credentials.')
      toast.error(err.message)
      return
    }
    activeCredential.value = (await res.json()) as CredentialPayload
    toast.success(`Credentials rotated for ${props.database.logical_name}.`)
    router.reload()
  } catch {
    toast.error('Network error while rotating credentials.')
  } finally {
    rotating.value = false
  }
}

const confirmRevoke = async (): Promise<void> => {
  if (!props.database || revoking.value) return
  revoking.value = true
  try {
    const res = await fetch(`/databases/${props.database.id}/revoke`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ generation: props.database.generation }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to revoke credentials.')
      toast.error(err.message)
      return
    }
    toast.success(`Credentials revoked for ${props.database.logical_name}.`)
    revokeDialogOpen.value = false
    router.reload()
  } catch {
    toast.error('Network error while revoking credentials.')
  } finally {
    revoking.value = false
  }
}

const runLifecycle = async (action: 'suspend' | 'resume' | 'delete'): Promise<void> => {
  if (!props.database || lifecycleBusy.value) return
  lifecycleBusy.value = true
  try {
    const res = await fetch(`/databases/${props.database.id}/${action}`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ generation: props.database.generation }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, `Unable to ${action} database.`)
      toast.error(err.message)
      return
    }
    suspendDialogOpen.value = false
    deleteDialogOpen.value = false
    deleteConfirmName.value = ''
    toast.success(
      action === 'suspend'
        ? `${props.database.logical_name} suspended.`
        : action === 'resume'
          ? `${props.database.logical_name} resumed.`
          : `${props.database.logical_name} deleted.`,
    )
    if (action === 'delete') {
      router.visit('/databases')
      return
    }
    router.reload()
  } catch {
    toast.error(`Network error while attempting to ${action} database.`)
  } finally {
    lifecycleBusy.value = false
  }
}
</script>

<template>
  <AppLayout active-nav="databases" :plan-label="planLabel" :studio-context="studioContext">
    <div v-if="!props.database" class="mx-auto flex max-w-[440px] flex-col items-center gap-4 py-16 text-center">
      <h1 class="text-xl text-foreground">Database not found</h1>
      <p class="text-sm text-muted-foreground">
        This database resource does not exist or you do not have access to view it.
      </p>
      <Button as-child variant="outline">
        <Link href="/databases">Back to Databases</Link>
      </Button>
    </div>

    <div v-else class="flex flex-col gap-6">
      <!-- Breadcrumb -->
      <div class="flex items-center gap-2 text-xs text-muted-foreground">
        <Link href="/databases" class="underline underline-offset-4 hover:text-foreground">Databases</Link>
        <span>/</span>
        <span class="font-mono text-foreground">{{ props.database.logical_name }}</span>
      </div>

      <!-- Header -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3">
          <h1 class="font-mono text-2xl tracking-[-0.01em] text-foreground">
            {{ props.database.logical_name }}
          </h1>
          <span class="text-xs tabular-nums text-muted-foreground">gen {{ props.database.generation }}</span>
          <StatusBadge :badge="props.database.badge" />
          <StatusBadge
            :badge="
              props.database.activated
                ? { key: 'activated', label: 'Activated', tone: 'positive', description: 'External connection observed.' }
                : { key: 'pending', label: 'Pending activation', tone: 'neutral', description: 'Awaiting first external connection.' }
            "
          />
        </div>

        <Button
          v-if="props.database.status === 'ready'"
          as-child
        >
          <Link :href="`/databases/${props.database.id}/studio`">Open Studio</Link>
        </Button>
        <Button v-else disabled>Open Studio</Button>
      </div>

      <!-- Two-Column Grid -->
      <div class="grid gap-4 lg:grid-cols-2">
        <!-- Connection Info Card -->
        <Card v-if="props.connection">
          <CardHeader>
            <CardTitle class="text-base">Connection details</CardTitle>
            <CardDescription>
              Passwords are revealed only once upon provisioning or rotation.
            </CardDescription>
          </CardHeader>
          <CardContent class="flex flex-col gap-2 text-sm">
            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">Host</span>
              <div class="flex min-w-0 items-center gap-1">
                <span class="truncate font-mono text-xs">{{ props.connection.host }}</span>
                <CopyButton :value="props.connection.host" label="Copy host" />
              </div>
            </div>
            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">Port</span>
              <div class="flex items-center gap-1">
                <span class="font-mono text-xs tabular-nums">{{ props.connection.port }}</span>
                <CopyButton :value="String(props.connection.port)" label="Copy port" />
              </div>
            </div>
            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">Database</span>
              <div class="flex min-w-0 items-center gap-1">
                <span class="truncate font-mono text-xs">{{ props.connection.database }}</span>
                <CopyButton :value="props.connection.database" label="Copy database name" />
              </div>
            </div>
            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">Role</span>
              <div class="flex min-w-0 items-center gap-1">
                <span class="truncate font-mono text-xs">{{ props.connection.role }}</span>
                <CopyButton :value="props.connection.role" label="Copy role" />
              </div>
            </div>
            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">SSL mode</span>
              <span class="font-mono text-xs">{{ props.connection.sslMode }}</span>
            </div>
            <div class="flex items-center justify-between gap-2 rounded-md bg-muted px-3 py-2">
              <span class="truncate font-mono text-xs text-foreground">{{ props.connection.maskedUri }}</span>
              <CopyButton :value="props.connection.maskedUri" label="Copy connection URI template" />
            </div>
          </CardContent>
        </Card>

        <!-- Status & Activation Truth Card -->
        <Card>
          <CardHeader>
            <CardTitle class="text-base">Provisioning & activation truth</CardTitle>
            <CardDescription>
              Provisioning verification and external Activation are tracked separately.
            </CardDescription>
          </CardHeader>
          <CardContent class="flex flex-col gap-4 text-sm">
            <div class="flex flex-col gap-1">
              <span class="text-xs text-muted-foreground">Provisioning status</span>
              <div class="flex items-center gap-2">
                <StatusBadge :badge="props.database.badge" />
                <span class="text-xs text-muted-foreground">{{ props.database.badge.description }}</span>
              </div>
            </div>
            <div class="flex flex-col gap-1">
              <span class="text-xs text-muted-foreground">Activation</span>
              <p class="text-xs text-foreground">
                {{
                  props.database.activated
                    ? `Qualifying external PostgreSQL connection observed (${formatFullTimestamp(props.database.activated_at)}).`
                    : 'Awaiting first qualifying external PostgreSQL connection. Studio-only activity never counts as Activation.'
                }}
              </p>
            </div>
            <div class="grid grid-cols-2 gap-3 border-t border-border pt-3 text-xs">
              <div>
                <span class="text-muted-foreground">Generation</span>
                <p class="mt-0.5 font-mono tabular-nums text-foreground">{{ props.database.generation }}</p>
              </div>
              <div>
                <span class="text-muted-foreground">Created</span>
                <p class="mt-0.5 tabular-nums text-foreground" :title="formatFullTimestamp(props.database.created_at)">
                  {{ formatRelativeTimestamp(props.database.created_at) }}
                </p>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Credentials Card -->
      <Card v-if="props.database.status !== 'deleted'">
        <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <CardTitle class="text-base">Credentials</CardTitle>
            <CardDescription>
              Rotation invalidates old passwords, terminates active sessions, and displays the new secret once.
            </CardDescription>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <Button variant="outline" :disabled="rotating" @click="rotateCredential">
              <Spinner v-if="rotating" data-icon="inline-start" />
              <span>{{ rotating ? 'Rotating…' : 'Rotate credentials' }}</span>
            </Button>
            <Button variant="destructive" @click="revokeDialogOpen = true">
              Revoke credentials
            </Button>
          </div>
        </CardHeader>
      </Card>

      <!-- Lifecycle / Danger Zone Card -->
      <Card v-if="props.database.status !== 'deleted'">
        <CardHeader>
          <CardTitle class="text-base">Lifecycle & danger zone</CardTitle>
          <CardDescription>
            Manage runtime availability or permanently delete this database resource.
          </CardDescription>
        </CardHeader>
        <CardContent class="flex flex-col gap-4">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
            <div class="flex flex-col gap-0.5">
              <span class="text-sm text-foreground">
                {{ props.database.status === 'suspended' ? 'Resume database' : 'Suspend database' }}
              </span>
              <span class="text-xs text-muted-foreground">
                {{
                  props.database.status === 'suspended'
                    ? 'Re-enables role login for this generation.'
                    : 'Disables role login and terminates active sessions without deleting data.'
                }}
              </span>
            </div>
            <Button
              v-if="props.database.status === 'suspended'"
              variant="outline"
              :disabled="lifecycleBusy"
              @click="runLifecycle('resume')"
            >
              <Spinner v-if="lifecycleBusy" data-icon="inline-start" />
              <span>{{ lifecycleBusy ? 'Resuming…' : 'Resume database' }}</span>
            </Button>
            <Button
              v-else-if="props.database.status === 'ready'"
              variant="outline"
              :disabled="lifecycleBusy"
              @click="suspendDialogOpen = true"
            >
              Suspend database
            </Button>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-sm text-destructive">Delete database</span>
              <span class="text-xs text-muted-foreground">
                Permanently drops the logical database and dedicated role. This action cannot be undone.
              </span>
            </div>
            <Button variant="destructive" @click="deleteConfirmName = ''; deleteDialogOpen = true">
              Delete database
            </Button>
          </div>
        </CardContent>
      </Card>

      <!-- Scoped Redacted Audit Events -->
      <section class="flex flex-col gap-3">
        <h2 class="text-base text-foreground">Database activity</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Action</TableHead>
              <TableHead>Outcome</TableHead>
              <TableHead>Timestamp</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="event in props.auditEvents" :key="event.id">
              <TableCell class="font-mono text-xs">{{ event.action }}</TableCell>
              <TableCell>
                <StatusBadge :badge="outcomeBadgeMeta(event.outcome)" />
              </TableCell>
              <TableCell class="tabular-nums text-muted-foreground" :title="formatFullTimestamp(event.created_at)">
                {{ formatRelativeTimestamp(event.created_at) }}
              </TableCell>
            </TableRow>
            <TableRow v-if="props.auditEvents.length === 0">
              <TableCell colspan="3" class="py-6 text-center text-muted-foreground">
                No audit events recorded for this database yet.
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </section>
    </div>

    <!-- Revoke Dialog -->
    <AlertDialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
      <AlertDialogContent v-if="props.database">
        <AlertDialogHeader>
          <AlertDialogTitle>Revoke credentials for {{ props.database.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This terminates active connections and disables login for generation {{ props.database.generation }}.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="revoking" @click="revokeDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" :disabled="revoking" @click="confirmRevoke">
            <Spinner v-if="revoking" data-icon="inline-start" />
            <span>{{ revoking ? 'Revoking…' : 'Revoke credentials' }}</span>
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <!-- Suspend Dialog -->
    <AlertDialog :open="suspendDialogOpen" @update:open="suspendDialogOpen = $event">
      <AlertDialogContent v-if="props.database">
        <AlertDialogHeader>
          <AlertDialogTitle>Suspend {{ props.database.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            Active PostgreSQL connections for generation {{ props.database.generation }} will be terminated and login disabled until resumed.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="lifecycleBusy" @click="suspendDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction :disabled="lifecycleBusy" @click="runLifecycle('suspend')">
            <Spinner v-if="lifecycleBusy" data-icon="inline-start" />
            <span>{{ lifecycleBusy ? 'Suspending…' : 'Suspend database' }}</span>
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <!-- Delete Confirmation Dialog (Typed Name Required) -->
    <AlertDialog :open="deleteDialogOpen" @update:open="deleteDialogOpen = $event">
      <AlertDialogContent v-if="props.database">
        <AlertDialogHeader>
          <AlertDialogTitle>Delete {{ props.database.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This permanently deletes generation {{ props.database.generation }} and its dedicated PostgreSQL role. Type
            <span class="font-mono text-foreground">{{ props.database.logical_name }}</span> to confirm.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <div class="flex flex-col gap-1.5 py-2">
          <Label for="delete-confirm-name">Confirm logical name</Label>
          <Input
            id="delete-confirm-name"
            v-model="deleteConfirmName"
            type="text"
            autocomplete="off"
            class="font-mono"
            :placeholder="props.database.logical_name"
          />
        </div>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="lifecycleBusy" @click="deleteDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction
            variant="destructive"
            :disabled="!canDelete || lifecycleBusy"
            @click="runLifecycle('delete')"
          >
            <Spinner v-if="lifecycleBusy" data-icon="inline-start" />
            <span>{{ lifecycleBusy ? 'Deleting…' : 'Delete database' }}</span>
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="activeCredential = null" />
  </AppLayout>
</template>
