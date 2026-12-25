<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { RefreshCw } from 'lucide-vue-next'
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import ConnectionSnippets from '../../Components/ConnectionSnippets.vue'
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
  logicalName?: string
  version: number
  oneTimePassword: string
  notice: string
  connection?: Omit<ConnectionInfo, 'maskedUri'> | null
}

const props = defineProps<{
  founding50: { slot_number: number; status: string } | null
  database: DatabaseDetail | null
  connection: ConnectionInfo | null
  auditEvents: AuditItem[]
}>()

const activeTab = ref<'connect' | 'settings'>('connect')
const checkingStatus = ref(false)
const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))

const checkStatus = (): void => {
  if (checkingStatus.value) return
  checkingStatus.value = true
  router.reload({
    only: ['database'],
    onFinish: () => {
      checkingStatus.value = false
    },
  })
}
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
      const err = await parseApiError(res, 'Unable to rotate password.')
      toast.error(err.message)
      return
    }
    activeCredential.value = (await res.json()) as CredentialPayload
    toast.success(`New password generated for ${props.database.logical_name}.`)
    router.reload()
  } catch {
    toast.error('Network error while rotating password.')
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
      const err = await parseApiError(res, 'Unable to revoke access.')
      toast.error(err.message)
      return
    }
    toast.success(`Access revoked for ${props.database.logical_name}.`)
    revokeDialogOpen.value = false
    router.reload()
  } catch {
    toast.error('Network error while revoking access.')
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
        This database does not exist or you do not have access to view it.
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

      <!-- Header (Neon-style: one clear DB status, no internal gen jargon) -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="font-mono text-2xl tracking-[-0.01em] text-foreground">
              {{ props.database.logical_name }}
            </h1>
            <StatusBadge :badge="props.database.badge" />
          </div>

          <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
            <span
              class="inline-block size-1.5 rounded-full"
              :class="props.database.activated ? 'bg-emerald-600' : 'bg-muted-foreground/40'"
            />
            <span>
              {{
                props.database.activated
                  ? `Connected · first app seen ${formatRelativeTimestamp(props.database.activated_at)}`
                  : 'No app connected yet'
              }}
            </span>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label="Check connection status"
              title="Check connection status"
              class="size-6"
              :disabled="checkingStatus"
              @click="checkStatus"
            >
              <RefreshCw class="size-3" :class="{ 'animate-spin': checkingStatus }" />
            </Button>
          </div>
        </div>

        <Button v-if="props.database.status === 'ready'" as-child>
          <Link :href="`/databases/${props.database.id}/studio`">Open Studio</Link>
        </Button>
        <Button v-else disabled>Open Studio</Button>
      </div>

      <!-- Connect / Settings Tabs -->
      <Tabs v-model="activeTab" class="flex flex-col gap-6">
        <TabsList class="w-fit">
          <TabsTrigger value="connect">Connect</TabsTrigger>
          <TabsTrigger value="settings">Settings</TabsTrigger>
        </TabsList>

        <!-- CONNECT TAB (default) -->
        <TabsContent value="connect" class="mt-0 flex flex-col gap-6">
          <Card v-if="props.connection">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
              <div class="flex flex-col gap-1">
                <CardTitle class="text-base">Connection details</CardTitle>
                <CardDescription>
                  Passwords are shown once when created or rotated.
                  {{ props.connection.sslMode === 'disable' ? 'TLS is disabled for local development.' : 'TLS (sslmode=require) is required.' }}
                </CardDescription>
              </div>
              <Button
                v-if="props.database.status !== 'deleted'"
                variant="outline"
                size="sm"
                :disabled="rotating"
                @click="rotateCredential"
              >
                <Spinner v-if="rotating" data-icon="inline-start" />
                <span>{{ rotating ? 'Generating…' : 'Generate new password' }}</span>
              </Button>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
              <div class="flex items-center justify-between gap-2 rounded-md bg-muted px-3 py-2">
                <code class="truncate font-mono text-xs text-foreground">{{ props.connection.maskedUri }}</code>
                <CopyButton :value="props.connection.maskedUri" label="Copy connection string template" />
              </div>
              <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                  <div class="min-w-0">
                    <span class="block text-[11px] text-muted-foreground">Host</span>
                    <code class="block truncate font-mono text-xs">{{ props.connection.host }}</code>
                  </div>
                  <CopyButton :value="props.connection.host" label="Copy host" />
                </div>
                <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                  <div>
                    <span class="block text-[11px] text-muted-foreground">Port</span>
                    <code class="block font-mono text-xs tabular-nums">{{ props.connection.port }}</code>
                  </div>
                  <CopyButton :value="String(props.connection.port)" label="Copy port" />
                </div>
                <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                  <div class="min-w-0">
                    <span class="block text-[11px] text-muted-foreground">Database</span>
                    <code class="block truncate font-mono text-xs">{{ props.connection.database }}</code>
                  </div>
                  <CopyButton :value="props.connection.database" label="Copy database name" />
                </div>
                <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                  <div class="min-w-0">
                    <span class="block text-[11px] text-muted-foreground">Role</span>
                    <code class="block truncate font-mono text-xs">{{ props.connection.role }}</code>
                  </div>
                  <CopyButton :value="props.connection.role" label="Copy role" />
                </div>
                <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                  <div>
                    <span class="block text-[11px] text-muted-foreground">SSL mode</span>
                    <code class="block font-mono text-xs">{{ props.connection.sslMode }}</code>
                  </div>
                </div>
              </div>
            </CardContent>
          </Card>

          <!-- Quickstart Code Snippets -->
          <Card v-if="props.connection">
            <CardHeader>
              <CardTitle class="text-base">Quickstart</CardTitle>
              <CardDescription>
                Replace <code class="font-mono text-xs">&lt;YOUR_PASSWORD&gt;</code> with the password shown when you created or rotated credentials.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <ConnectionSnippets :connection="props.connection" />
            </CardContent>
          </Card>
        </TabsContent>

        <!-- SETTINGS TAB -->
        <TabsContent value="settings" class="mt-0 flex flex-col gap-6">
          <Card v-if="props.database.status !== 'deleted'">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
              <div class="flex flex-col gap-1">
                <CardTitle class="text-base">Credentials</CardTitle>
                <CardDescription>
                  Rotating generates a new password once and terminates active sessions using the old one.
                </CardDescription>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" :disabled="rotating" @click="rotateCredential">
                  <Spinner v-if="rotating" data-icon="inline-start" />
                  <span>{{ rotating ? 'Rotating…' : 'Rotate password' }}</span>
                </Button>
                <Button variant="destructive" @click="revokeDialogOpen = true">
                  Revoke access
                </Button>
              </div>
            </CardHeader>
          </Card>

          <Card v-if="props.database.status !== 'deleted'">
            <CardHeader>
              <CardTitle class="text-base">Lifecycle & danger zone</CardTitle>
              <CardDescription>
                Manage runtime availability or permanently delete this database.
              </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
              <div
                v-if="props.database.status === 'suspended' || props.database.status === 'ready'"
                class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4"
              >
                <div class="flex flex-col gap-0.5">
                  <span class="text-sm text-foreground">
                    {{ props.database.status === 'suspended' ? 'Resume database' : 'Suspend database' }}
                  </span>
                  <span class="text-xs text-muted-foreground">
                    {{
                      props.database.status === 'suspended'
                        ? 'Re-enables login for this generation.'
                        : 'Disables login and closes active sessions without deleting data.'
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
                  v-else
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
                    Permanently deletes this database and its role. This cannot be undone.
                  </span>
                </div>
                <Button variant="destructive" @click="deleteConfirmName = ''; deleteDialogOpen = true">
                  Delete database
                </Button>
              </div>
            </CardContent>
          </Card>

          <!-- Scoped Activity Table (directly on page ground) -->
          <section class="flex flex-col gap-3">
            <h2 class="text-base text-foreground">Database activity</h2>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Action</TableHead>
                  <TableHead>Outcome</TableHead>
                  <TableHead>When</TableHead>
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
                    No activity recorded for this database yet.
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </section>
        </TabsContent>
      </Tabs>
    </div>

    <!-- Revoke Dialog -->
    <AlertDialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
      <AlertDialogContent v-if="props.database">
        <AlertDialogHeader>
          <AlertDialogTitle>Revoke access for {{ props.database.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This closes active connections and disables login for generation {{ props.database.generation }}.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="revoking" @click="revokeDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" :disabled="revoking" @click="confirmRevoke">
            <Spinner v-if="revoking" data-icon="inline-start" />
            <span>{{ revoking ? 'Revoking…' : 'Revoke access' }}</span>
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
            Active connections for generation {{ props.database.generation }} will close and login will pause until resumed.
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

    <!-- Delete Dialog -->
    <AlertDialog :open="deleteDialogOpen" @update:open="deleteDialogOpen = $event">
      <AlertDialogContent v-if="props.database">
        <AlertDialogHeader>
          <AlertDialogTitle>Delete {{ props.database.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This permanently deletes generation {{ props.database.generation }} and its PostgreSQL role. Type
            <span class="font-mono text-foreground">{{ props.database.logical_name }}</span> to confirm.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <div class="flex flex-col gap-1.5 py-2">
          <Label for="delete-confirm-name">Confirm database name</Label>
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
