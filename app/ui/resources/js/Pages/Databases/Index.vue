<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
import { formatPlanLabel } from '@/lib/plan'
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
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import CreateDatabaseDialog from '../../Components/CreateDatabaseDialog.vue'
import OneTimeCredentialModal from '../../Components/OneTimeCredentialModal.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import AppLayout from '../../Layouts/AppLayout.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning' | 'destructive'
  description: string
}

interface Founding50Info {
  slot_number: number
  status: string
}

interface DatabaseItem {
  id: string
  logical_name: string
  generation: number
  status: string
  activated: boolean
  badge: BadgeMeta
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
    founding50: Founding50Info | null
    databases: DatabaseItem[]
    admissionPaused?: boolean
  }>(),
  {
    admissionPaused: false,
  },
)

const search = ref('')
const statusFilter = ref('active')
const createDialogOpen = ref(false)
const activeCredential = ref<CredentialPayload | null>(null)
const rotatingId = ref<string | null>(null)
const revokeTarget = ref<DatabaseItem | null>(null)
const revokeDialogOpen = ref(false)
const revoking = ref(false)

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))

const filteredDatabases = computed(() => {
  const q = search.value.trim().toLowerCase()
  return props.databases.filter((db) => {
    if (statusFilter.value === 'active' && db.status === 'deleted') return false
    if (statusFilter.value !== 'active' && statusFilter.value !== 'all' && db.status !== statusFilter.value) {
      return false
    }
    if (q && !db.logical_name.toLowerCase().includes(q)) return false
    return true
  })
})

const rotateCredential = async (db: DatabaseItem): Promise<void> => {
  if (rotatingId.value) return
  rotatingId.value = db.id
  try {
    const res = await fetch(`/databases/${db.id}/rotate`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ generation: db.generation }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, `Unable to rotate credentials for ${db.logical_name}.`)
      toast.error(err.message)
      return
    }
    activeCredential.value = (await res.json()) as CredentialPayload
    toast.success(`Credentials rotated for ${db.logical_name}.`)
    router.reload()
  } catch {
    toast.error('Network error while rotating credentials.')
  } finally {
    rotatingId.value = null
  }
}

const requestRevoke = (db: DatabaseItem): void => {
  revokeTarget.value = db
  revokeDialogOpen.value = true
}

const confirmRevoke = async (): Promise<void> => {
  const db = revokeTarget.value
  if (!db || revoking.value) return
  revoking.value = true
  try {
    const res = await fetch(`/databases/${db.id}/revoke`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ generation: db.generation }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, `Unable to revoke credentials for ${db.logical_name}.`)
      toast.error(err.message)
      return
    }
    toast.success(`Credentials revoked for ${db.logical_name}.`)
    revokeDialogOpen.value = false
    revokeTarget.value = null
    router.reload()
  } catch {
    toast.error('Network error while revoking credentials.')
  } finally {
    revoking.value = false
  }
}
</script>

<template>
  <AppLayout active-nav="databases" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <Alert v-if="props.admissionPaused" variant="destructive">
        <AlertDescription>
          Provisioning is temporarily paused by the Admission Gate. Existing databases remain accessible.
        </AlertDescription>
      </Alert>

      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl tracking-[-0.01em] text-foreground">Databases</h1>
          <p class="text-sm text-muted-foreground">
            Managed PostgreSQL 16 logical databases in this workspace.
          </p>
        </div>
        <Button @click="createDialogOpen = true">Create database</Button>
      </div>

      <!-- Filter Row -->
      <div class="flex flex-wrap items-center gap-3">
        <Input
          v-model="search"
          type="search"
          placeholder="Search by logical name…"
          class="max-w-xs"
        />
        <Select v-model="statusFilter">
          <SelectTrigger class="w-[180px]">
            <SelectValue placeholder="Filter status" />
          </SelectTrigger>
          <SelectContent>
            <SelectGroup>
              <SelectItem value="active">Active (hide deleted)</SelectItem>
              <SelectItem value="all">All statuses</SelectItem>
              <SelectItem value="ready">Ready</SelectItem>
              <SelectItem value="provisioning">Provisioning</SelectItem>
              <SelectItem value="pending">Pending</SelectItem>
              <SelectItem value="suspended">Suspended</SelectItem>
              <SelectItem value="failed">Failed</SelectItem>
              <SelectItem value="deleted">Deleted</SelectItem>
            </SelectGroup>
          </SelectContent>
        </Select>
      </div>

      <!-- Databases Table (directly on page ground) -->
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
          <TableRow v-for="db in filteredDatabases" :key="db.id">
            <TableCell>
              <Link
                :href="`/databases/${db.id}`"
                class="font-mono text-xs text-foreground underline underline-offset-4"
              >
                {{ db.logical_name }}
              </Link>
            </TableCell>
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
                <Button as-child variant="outline" size="sm">
                  <Link :href="`/databases/${db.id}`">Manage</Link>
                </Button>
                <Button
                  v-if="db.status !== 'deleted'"
                  variant="outline"
                  size="sm"
                  :disabled="rotatingId === db.id"
                  @click="rotateCredential(db)"
                >
                  <Spinner v-if="rotatingId === db.id" data-icon="inline-start" />
                  <span>{{ rotatingId === db.id ? 'Rotating…' : 'Rotate' }}</span>
                </Button>
                <Button
                  v-if="db.status !== 'deleted'"
                  variant="destructive"
                  size="sm"
                  @click="requestRevoke(db)"
                >
                  Revoke
                </Button>
              </div>
            </TableCell>
          </TableRow>
          <TableRow v-if="filteredDatabases.length === 0">
            <TableCell colspan="5" class="py-10 text-center">
              <div class="flex flex-col items-center gap-3">
                <p class="text-sm text-muted-foreground">
                  {{ props.databases.length === 0 ? 'No databases provisioned yet.' : 'No databases match the current filter.' }}
                </p>
                <Button v-if="props.databases.length === 0" @click="createDialogOpen = true">
                  Create your first database
                </Button>
                <Button
                  v-else
                  variant="outline"
                  size="sm"
                  @click="search = ''; statusFilter = 'active'"
                >
                  Reset filters
                </Button>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>

    <CreateDatabaseDialog
      :open="createDialogOpen"
      @update:open="createDialogOpen = $event"
      @created="router.reload()"
      @ready="(cred) => { activeCredential = cred }"
    />

    <AlertDialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
      <AlertDialogContent v-if="revokeTarget">
        <AlertDialogHeader>
          <AlertDialogTitle>Revoke credentials for {{ revokeTarget.logical_name }}</AlertDialogTitle>
          <AlertDialogDescription>
            This terminates active connections and disables login for generation {{ revokeTarget.generation }}.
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

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="activeCredential = null" />
  </AppLayout>
</template>
