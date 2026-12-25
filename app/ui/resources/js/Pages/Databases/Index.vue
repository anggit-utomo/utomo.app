<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { formatPlanLabel } from '@/lib/plan'
import { Alert, AlertDescription } from '@/components/ui/alert'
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import CreateDatabaseDialog, { type ReadyCredentialPayload } from '../../Components/CreateDatabaseDialog.vue'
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
const activeCredential = ref<ReadyCredentialPayload | null>(null)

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

const dismissCredential = (): void => {
  const targetId = activeCredential.value?.databaseResourceId
  activeCredential.value = null
  if (targetId) {
    router.visit(`/databases/${targetId}`)
    return
  }
  router.reload()
}
</script>

<template>
  <AppLayout active-nav="databases" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <Alert v-if="props.admissionPaused" variant="destructive">
        <AlertDescription>
          New database creation is temporarily paused to protect node capacity. Existing databases keep running.
        </AlertDescription>
      </Alert>

      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl tracking-[-0.01em] text-foreground">Databases</h1>
          <p class="text-sm text-muted-foreground">
            Your PostgreSQL 16 databases.
          </p>
        </div>
        <Button @click="createDialogOpen = true">Create database</Button>
      </div>

      <!-- Filter Row -->
      <div class="flex flex-wrap items-center gap-3">
        <Input
          v-model="search"
          type="search"
          aria-label="Search databases"
          placeholder="Search by name…"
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
              <SelectItem value="provisioning">Creating</SelectItem>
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
            <TableHead>Status</TableHead>
            <TableHead>Connection</TableHead>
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
            <TableCell>
              <StatusBadge :badge="db.badge" />
            </TableCell>
            <TableCell>
              <StatusBadge
                :badge="
                  db.activated
                    ? { key: 'connected', label: 'Connected', tone: 'positive', description: 'External app connection observed.' }
                    : { key: 'not_connected', label: 'Not connected yet', tone: 'neutral', description: 'Waiting for your first app connection.' }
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
              </div>
            </TableCell>
          </TableRow>
          <TableRow v-if="filteredDatabases.length === 0">
            <TableCell colspan="4" class="py-10 text-center">
              <div class="flex flex-col items-center gap-3">
                <p class="text-sm text-muted-foreground">
                  {{ props.databases.length === 0 ? 'No databases created yet.' : 'No databases match the current filter.' }}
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

    <OneTimeCredentialModal :credential="activeCredential" @dismiss="dismissCredential" />
  </AppLayout>
</template>
