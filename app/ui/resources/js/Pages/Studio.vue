<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RefreshCw } from '@lucide/vue'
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
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyTitle } from '@/components/ui/empty'
import { Kbd, KbdGroup } from '@/components/ui/kbd'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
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
import { formatPlanLabel } from '@/lib/plan'
import SqlEditor from '../Components/SqlEditor.vue'
import AppLayout from '../Layouts/AppLayout.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning'
  description: string
}

interface DatabaseMeta {
  id: string
  logical_name: string
  generation: number
  status: string
  badge: BadgeMeta
}

interface StudioLimits {
  plan: string
  statement_timeout_ms: number
  max_rows: number
  replication_insights: boolean
}

interface MetricPayload {
  state: 'value' | 'absent' | 'stale' | 'denied' | 'unknown'
  value: number | string | null
  unit: string | null
  reason: string | null
}

interface InsightsPayload {
  plan: string
  database_size_bytes: MetricPayload
  active_connections: MetricPayload
  backup_status: MetricPayload
  replication_lag: MetricPayload
  sessions: Array<{ application_name: string; state: string; backend_start: string | null }>
}

interface DropPreview {
  schema: string
  table: string
  has_dependencies: boolean
  referencing_foreign_keys: Array<{ schema: string; table: string; constraint_name: string }>
  referencing_views: Array<{ schema: string; view: string }>
  mode_default: string
  safe_to_drop_restrict: boolean
}

const props = defineProps<{
  database: DatabaseMeta
  limits: StudioLimits
}>()

type TabKey = 'explorer' | 'schema' | 'data' | 'sql' | 'insights'
const activeTab = ref<TabKey>('explorer')
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

// Explorer (H01)
const schemas = ref<string[]>([])
const selectedSchema = ref('public')
const objects = ref<Array<{ name: string; type: string }>>([])
const selectedTable = ref<string | null>(null)
const tableDetails = ref<{
  columns: Array<{ name: string; data_type: string; nullable: boolean; default: string | null; is_primary_key: boolean }>
  indexes: Array<{ name: string; is_unique: boolean; is_primary: boolean; columns: string[] }>
  constraints: Array<{ name: string; type: string; definition: string }>
} | null>(null)

// Schema (H02)
const dropPreview = ref<DropPreview | null>(null)
const dropDialogOpen = ref(false)
const confirmCascade = ref(false)

// Data (H03)
const dataRows = ref<{
  read_only: boolean
  key_columns: string[]
  columns: string[]
  rows: Array<Record<string, unknown>>
  truncated: boolean
} | null>(null)

// SQL (H04)
const sqlText = ref('SELECT current_database(), current_user, now();')
const sqlMode = ref<'read_only' | 'read_write'>('read_only')
const writeModeDialogOpen = ref(false)
const sqlRunning = ref(false)
const sqlResult = ref<{
  mode: string
  columns: string[]
  rows: Array<Record<string, unknown>>
  row_count: number
  truncated: boolean
  duration_ms: number
  statement_sha256: string
} | null>(null)

// Insights (H05)
const insights = ref<InsightsPayload | null>(null)
const insightsLoading = ref(false)
const insightsError = ref<string | null>(null)

const planLabel = computed(() => formatPlanLabel(props.limits.plan))
const baseUrl = `/databases/${props.database.id}/studio`

const loadSchemas = async (): Promise<void> => {
  error.value = null
  const res = await fetch(`${baseUrl}/explorer/schemas`, { headers: { Accept: 'application/json' } })
  const data = (await res.json()) as { schemas?: string[]; error?: string }
  if (!res.ok) {
    error.value = data.error ?? 'Unable to load schemas.'
    return
  }
  schemas.value = data.schemas ?? []
  if (schemas.value.includes('public')) {
    selectedSchema.value = 'public'
  } else if (schemas.value.length > 0) {
    selectedSchema.value = schemas.value[0]
  }
  await loadObjects()
}

const objectsLoading = ref(false)

const loadObjects = async (): Promise<void> => {
  error.value = null
  objectsLoading.value = true
  try {
    const res = await fetch(`${baseUrl}/explorer/objects?schema=${encodeURIComponent(selectedSchema.value)}`, {
      headers: { Accept: 'application/json' },
    })
    const data = (await res.json()) as { objects?: Array<{ name: string; type: string }>; error?: string }
    if (!res.ok) {
      error.value = data.error ?? 'Unable to load objects.'
      return
    }
    objects.value = data.objects ?? []
  } finally {
    objectsLoading.value = false
  }
}

const onSelectTableFromDropdown = async (value: unknown): Promise<void> => {
  if (typeof value !== 'string') return
  await selectObject(value)
  if (activeTab.value === 'data') {
    await loadDataRows()
  }
}

const selectSchema = async (value: unknown): Promise<void> => {
  if (typeof value !== 'string') return
  selectedSchema.value = value
  await loadObjects()
}

const selectObject = async (name: string): Promise<void> => {
  selectedTable.value = name
  dropPreview.value = null
  dropDialogOpen.value = false
  confirmCascade.value = false
  error.value = null
  const res = await fetch(
    `${baseUrl}/explorer/describe?schema=${encodeURIComponent(selectedSchema.value)}&table=${encodeURIComponent(name)}`,
    { headers: { Accept: 'application/json' } },
  )
  const data = (await res.json()) as typeof tableDetails.value & { error?: string }
  if (!res.ok) {
    error.value = data?.error ?? 'Unable to describe object.'
    return
  }
  tableDetails.value = data
}

const previewDrop = async (table: string): Promise<void> => {
  error.value = null
  notice.value = null
  confirmCascade.value = false
  const res = await fetch(
    `${baseUrl}/schema/preview-drop?schema=${encodeURIComponent(selectedSchema.value)}&table=${encodeURIComponent(table)}`,
    { headers: { Accept: 'application/json' } },
  )
  const data = (await res.json()) as DropPreview & { error?: string }
  if (!res.ok) {
    error.value = data.error ?? 'Unable to preview dependencies.'
    return
  }
  dropPreview.value = data
  dropDialogOpen.value = true
}

const executeDrop = async (cascade: boolean): Promise<void> => {
  if (!dropPreview.value) return
  error.value = null
  notice.value = null
  const res = await fetch(`${baseUrl}/schema/drop`, {
    method: 'POST',
    headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
    body: JSON.stringify({
      schema: dropPreview.value.schema,
      table: dropPreview.value.table,
      cascade,
      confirmedCascade: cascade && confirmCascade.value,
    }),
  })
  const data = (await res.json()) as { dropped?: boolean; error?: string }
  if (!res.ok) {
    error.value = data.error ?? 'Unable to drop table.'
    return
  }
  notice.value = `Dropped ${dropPreview.value.schema}.${dropPreview.value.table}.`
  dropDialogOpen.value = false
  dropPreview.value = null
  selectedTable.value = null
  tableDetails.value = null
  await loadObjects()
}

const loadDataRows = async (): Promise<void> => {
  if (!selectedTable.value) return
  error.value = null
  const res = await fetch(
    `${baseUrl}/data/rows?schema=${encodeURIComponent(selectedSchema.value)}&table=${encodeURIComponent(selectedTable.value)}&limit=${props.limits.max_rows}`,
    { headers: { Accept: 'application/json' } },
  )
  const data = (await res.json()) as typeof dataRows.value & { error?: string }
  if (!res.ok) {
    error.value = data?.error ?? 'Unable to browse rows.'
    return
  }
  dataRows.value = data
}

const onSqlModeSelect = (value: unknown): void => {
  if (typeof value !== 'string') return
  if (value === 'read_write' && sqlMode.value === 'read_only') {
    writeModeDialogOpen.value = true
    return
  }
  sqlMode.value = value === 'read_write' ? 'read_write' : 'read_only'
}

const confirmReadWriteMode = (): void => {
  sqlMode.value = 'read_write'
  writeModeDialogOpen.value = false
}

const cancelReadWriteMode = (): void => {
  sqlMode.value = 'read_only'
  writeModeDialogOpen.value = false
}

const runSql = async (): Promise<void> => {
  if (!sqlText.value.trim() || sqlRunning.value) return
  sqlRunning.value = true
  error.value = null
  try {
    const res = await fetch(`${baseUrl}/sql/execute`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ sql: sqlText.value, mode: sqlMode.value }),
    })
    const data = (await res.json()) as typeof sqlResult.value & { error?: string }
    if (!res.ok) {
      error.value = data?.error ?? 'SQL execution failed.'
      return
    }
    sqlResult.value = data
  } finally {
    sqlRunning.value = false
  }
}

const loadInsights = async (): Promise<void> => {
  error.value = null
  insightsError.value = null
  insightsLoading.value = true
  try {
    const res = await fetch(`${baseUrl}/insights`, { headers: { Accept: 'application/json' } })
    const data = (await res.json()) as InsightsPayload & { error?: string }
    if (!res.ok) {
      insightsError.value = data.error ?? 'Metrics temporarily unavailable — retry in a moment.'
      error.value = insightsError.value
      return
    }
    insights.value = data
  } catch {
    insightsError.value = 'Network error while loading metrics — retry in a moment.'
    error.value = insightsError.value
  } finally {
    insightsLoading.value = false
  }
}

const onTabChange = async (value: string | number): Promise<void> => {
  const tab = String(value) as TabKey
  activeTab.value = tab
  error.value = null
  notice.value = null
  if (tab === 'explorer' && schemas.value.length === 0) await loadSchemas()
  if (tab === 'data') await loadDataRows()
  if (tab === 'insights') await loadInsights()
}

const formatMetric = (metric: MetricPayload): string => {
  if (metric.state !== 'value' || metric.value === null) {
    return 'Unavailable'
  }
  return metric.unit ? `${metric.value} ${metric.unit}` : String(metric.value)
}

onMounted(() => {
  void loadSchemas()
})
</script>

<template>
  <AppLayout
    active-nav="databases"
    :plan-label="planLabel"
    :studio-context="{
      logicalName: database.logical_name,
      generation: database.generation,
      badge: database.badge,
    }"
  >
    <Tabs :model-value="activeTab" class="flex flex-col gap-6" @update:model-value="onTabChange">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <TabsList aria-label="Database Studio modes">
          <TabsTrigger value="explorer">Explorer</TabsTrigger>
          <TabsTrigger value="schema">Schema</TabsTrigger>
          <TabsTrigger value="data">Data</TabsTrigger>
          <TabsTrigger value="sql">SQL</TabsTrigger>
          <TabsTrigger value="insights">Insights</TabsTrigger>
        </TabsList>

        <p class="text-xs tabular-nums text-muted-foreground">
          {{ sqlMode === 'read_only' ? 'Read-only' : 'Read-write' }} · Timeout {{ (limits.statement_timeout_ms / 1000).toFixed(0) }}s · Max {{ limits.max_rows }} rows
        </p>
      </div>

      <Alert v-if="error" variant="destructive">
        <AlertDescription>{{ error }}</AlertDescription>
      </Alert>

      <Alert v-if="notice" variant="success">
        <AlertDescription>{{ notice }}</AlertDescription>
      </Alert>

      <!-- H01: Explorer -->
      <TabsContent value="explorer" class="grid items-start gap-6 lg:grid-cols-[260px_1fr]">
        <Card size="sm">
          <CardHeader class="flex flex-row items-center justify-between gap-2">
            <CardTitle>Objects</CardTitle>
            <div class="flex items-center gap-1">
              <Select :model-value="selectedSchema" @update:model-value="selectSchema">
                <SelectTrigger size="sm" class="w-[106px]" aria-label="Schema">
                  <SelectValue placeholder="Schema" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem v-for="s in schemas" :key="s" :value="s">{{ s }}</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                aria-label="Refresh objects"
                title="Refresh objects"
                :disabled="objectsLoading"
                @click="loadObjects"
              >
                <RefreshCw :class="{ 'animate-spin': objectsLoading }" />
              </Button>
            </div>
          </CardHeader>
          <CardContent class="flex flex-col gap-1">
            <p v-if="objects.length === 0" class="text-xs text-muted-foreground">
              No tables or views in this schema yet.
            </p>
            <Button
              v-for="obj in objects"
              :key="obj.name"
              :variant="selectedTable === obj.name ? 'secondary' : 'ghost'"
              size="sm"
              class="w-full justify-between"
              @click="selectObject(obj.name)"
            >
              <span class="truncate font-mono text-xs">{{ obj.name }}</span>
              <Badge variant="outline">{{ obj.type }}</Badge>
            </Button>
          </CardContent>
        </Card>

        <div class="flex min-w-0 flex-col gap-6">
          <Empty v-if="objects.length === 0" class="rounded-lg bg-card shadow-card">
            <EmptyHeader>
              <EmptyTitle>No tables yet</EmptyTitle>
              <EmptyDescription>
                Create your first table in the SQL editor or run migrations from your app.
              </EmptyDescription>
            </EmptyHeader>
            <EmptyContent>
              <Button variant="outline" size="sm" @click="onTabChange('sql')">
                Open SQL editor
              </Button>
            </EmptyContent>
          </Empty>

          <Card v-else-if="!tableDetails" size="sm">
            <CardContent>
              <p class="text-sm text-muted-foreground">
                Select a table or view from Objects to inspect its columns, indexes, and constraints.
              </p>
            </CardContent>
          </Card>

          <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-4">
              <h2 class="font-mono text-base text-foreground">{{ selectedSchema }}.{{ selectedTable }}</h2>
              <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" @click="onTabChange('data')">Browse rows</Button>
                <Button variant="outline" size="sm" @click="onTabChange('schema')">Manage schema</Button>
              </div>
            </div>

            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Column</TableHead>
                  <TableHead>Type</TableHead>
                  <TableHead>Nullable</TableHead>
                  <TableHead>Default</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-for="col in tableDetails.columns" :key="col.name">
                  <TableCell class="font-mono text-xs">
                    <span class="flex items-center gap-2">
                      {{ col.name }}
                      <Badge v-if="col.is_primary_key" variant="secondary">PK</Badge>
                    </span>
                  </TableCell>
                  <TableCell class="font-mono text-xs text-muted-foreground">{{ col.data_type }}</TableCell>
                  <TableCell>{{ col.nullable ? 'Yes' : 'No' }}</TableCell>
                  <TableCell class="font-mono text-xs text-muted-foreground">{{ col.default ?? '—' }}</TableCell>
                </TableRow>
              </TableBody>
            </Table>

            <div class="grid gap-4 md:grid-cols-2">
              <div class="flex flex-col gap-2">
                <p class="text-xs text-muted-foreground">Indexes ({{ tableDetails.indexes.length }})</p>
                <div v-if="tableDetails.indexes.length > 0" class="flex flex-col gap-1.5">
                  <div v-for="idx in tableDetails.indexes" :key="idx.name" class="rounded-md bg-muted px-3 py-2 text-xs">
                    <span class="font-mono text-foreground">{{ idx.name }}</span>
                    <span class="ml-2 text-muted-foreground">
                      {{ idx.is_primary ? 'primary' : idx.is_unique ? 'unique' : 'index' }} ({{ idx.columns.join(', ') }})
                    </span>
                  </div>
                </div>
                <p v-else class="text-xs text-muted-foreground">No indexes.</p>
              </div>
              <div class="flex flex-col gap-2">
                <p class="text-xs text-muted-foreground">Constraints ({{ tableDetails.constraints.length }})</p>
                <div v-if="tableDetails.constraints.length > 0" class="flex flex-col gap-1.5">
                  <div v-for="con in tableDetails.constraints" :key="con.name" class="rounded-md bg-muted px-3 py-2 text-xs">
                    <div class="font-mono text-foreground">{{ con.name }}</div>
                    <div class="text-muted-foreground">{{ con.type }} · {{ con.definition }}</div>
                  </div>
                </div>
                <p v-else class="text-xs text-muted-foreground">No constraints.</p>
              </div>
            </div>
          </template>
        </div>
      </TabsContent>

      <!-- H02: Schema -->
      <TabsContent value="schema">
        <Card>
          <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
              <CardTitle>Schema changes</CardTitle>
              <CardDescription>Changes default to RESTRICT. Preview dependencies before removing any table.</CardDescription>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <Select :model-value="selectedTable ?? undefined" @update:model-value="onSelectTableFromDropdown">
                <SelectTrigger class="w-[180px]" aria-label="Select table">
                  <SelectValue placeholder="Choose table…" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem v-for="obj in objects" :key="obj.name" :value="obj.name">
                      {{ obj.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
              <Button v-if="selectedTable" variant="destructive" size="sm" @click="previewDrop(selectedTable)">
                Preview drop
              </Button>
            </div>
          </CardHeader>
          <CardContent v-if="!selectedTable">
            <p class="text-sm text-muted-foreground">
              Choose a table above to preview structural impact before dropping it.
            </p>
          </CardContent>
        </Card>

        <AlertDialog :open="dropDialogOpen" @update:open="dropDialogOpen = $event">
          <AlertDialogContent v-if="dropPreview">
            <AlertDialogHeader>
              <AlertDialogTitle>
                Drop table <span class="font-mono">{{ dropPreview.schema }}.{{ dropPreview.table }}</span>
              </AlertDialogTitle>
              <AlertDialogDescription>
                This permanently removes the table from this database.
                Referencing foreign keys: {{ dropPreview.referencing_foreign_keys.length }}.
                Referencing views: {{ dropPreview.referencing_views.length }}.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <div v-if="dropPreview.has_dependencies" class="flex flex-col gap-3">
              <div class="flex flex-col gap-1.5 rounded-md bg-muted px-3 py-2 text-xs">
                <p
                  v-for="fk in dropPreview.referencing_foreign_keys"
                  :key="`${fk.schema}.${fk.table}.${fk.constraint_name}`"
                  class="font-mono text-foreground"
                >
                  FK · {{ fk.schema }}.{{ fk.table }} ({{ fk.constraint_name }})
                </p>
                <p
                  v-for="view in dropPreview.referencing_views"
                  :key="`${view.schema}.${view.view}`"
                  class="font-mono text-foreground"
                >
                  View · {{ view.schema }}.{{ view.view }}
                </p>
              </div>
              <div class="flex items-center gap-2">
                <Checkbox id="confirm-cascade" v-model="confirmCascade" />
                <Label for="confirm-cascade" class="text-sm">
                  I understand cascading drop will remove dependent objects.
                </Label>
              </div>
            </div>
            <AlertDialogFooter>
              <AlertDialogCancel @click="dropDialogOpen = false">Cancel</AlertDialogCancel>
              <AlertDialogAction
                v-if="!dropPreview.has_dependencies"
                variant="destructive"
                @click="executeDrop(false)"
              >
                Drop table (RESTRICT)
              </AlertDialogAction>
              <AlertDialogAction
                v-else
                variant="destructive"
                :disabled="!confirmCascade"
                @click="executeDrop(true)"
              >
                Confirm drop (CASCADE)
              </AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </TabsContent>

      <!-- H03: Data -->
      <TabsContent value="data" class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex flex-wrap items-center gap-3">
            <Select :model-value="selectedTable ?? undefined" @update:model-value="onSelectTableFromDropdown">
              <SelectTrigger class="w-[200px]" aria-label="Select table to browse">
                <SelectValue placeholder="Choose table…" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem v-for="obj in objects" :key="obj.name" :value="obj.name">
                    {{ selectedSchema }}.{{ obj.name }}
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
            <span v-if="selectedTable && dataRows" class="text-xs tabular-nums text-muted-foreground">
              {{ dataRows.rows.length }} row(s){{ dataRows.truncated ? ` · Showing first ${limits.max_rows} rows` : '' }}
            </span>
          </div>

          <Button
            v-if="selectedTable"
            type="button"
            variant="outline"
            size="sm"
            @click="loadDataRows"
          >
            <RefreshCw data-icon="inline-start" />
            <span>Refresh</span>
          </Button>
        </div>

        <Card v-if="!selectedTable" size="sm">
          <CardContent>
            <p class="text-sm text-muted-foreground">
              Choose a table above to browse its rows.
            </p>
          </CardContent>
        </Card>

        <template v-else-if="dataRows">
          <Alert v-if="dataRows.read_only" variant="warning">
            <AlertDescription>Read-only: no verified unique row key on this table.</AlertDescription>
          </Alert>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead v-for="col in dataRows.columns" :key="col" class="font-mono">{{ col }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="(row, idx) in dataRows.rows" :key="idx">
                <TableCell v-for="col in dataRows.columns" :key="col" class="font-mono text-xs">
                  <span v-if="row[col] === null" class="italic text-muted-foreground">NULL</span>
                  <span v-else>{{ String(row[col]) }}</span>
                </TableCell>
              </TableRow>
              <TableRow v-if="dataRows.rows.length === 0">
                <TableCell :colspan="Math.max(1, dataRows.columns.length)" class="py-6 text-center text-muted-foreground">
                  No rows in this table yet.
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </template>
      </TabsContent>

      <!-- H04: SQL (CodeMirror 6) -->
      <TabsContent value="sql" class="flex flex-col gap-6">
        <Card>
          <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
              <CardTitle>SQL workspace</CardTitle>
              <Badge :variant="sqlMode === 'read_only' ? 'secondary' : 'warning'">
                {{ sqlMode === 'read_only' ? 'Read-only' : 'Read-write' }}
              </Badge>
            </div>
            <div class="flex items-center gap-2">
              <Select :model-value="sqlMode" @update:model-value="onSqlModeSelect">
                <SelectTrigger class="w-[140px]" aria-label="Execution mode">
                  <SelectValue placeholder="Mode" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="read_only">Read-only</SelectItem>
                    <SelectItem value="read_write">Read-write</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
              <Button :disabled="sqlRunning" @click="runSql">
                <Spinner v-if="sqlRunning" data-icon="inline-start" />
                {{ sqlRunning ? 'Running…' : 'Run query' }}
              </Button>
            </div>
          </CardHeader>
          <CardContent class="flex flex-col gap-3">
            <Alert v-if="sqlMode === 'read_write'" variant="warning">
              <AlertDescription>
                Read-write mode active. Changes apply directly to this database.
              </AlertDescription>
            </Alert>

            <SqlEditor v-model="sqlText" @run="runSql" />

            <div class="flex items-center justify-end gap-1.5 text-xs text-muted-foreground">
              <span>Press</span>
              <KbdGroup>
                <Kbd>⌘/Ctrl</Kbd>
                <span>+</span>
                <Kbd>Enter</Kbd>
              </KbdGroup>
              <span>to run query</span>
            </div>
          </CardContent>
        </Card>

        <section v-if="sqlResult" class="flex flex-col gap-3">
          <p
            class="text-xs tabular-nums"
            :class="sqlResult.columns.length === 0 ? 'text-success' : 'text-muted-foreground'"
          >
            <template v-if="sqlResult.columns.length === 0">
              Query executed successfully in {{ sqlResult.duration_ms }}ms.
            </template>
            <template v-else>
              {{ sqlResult.row_count }} row(s) · {{ sqlResult.duration_ms }}ms{{ sqlResult.truncated ? ` · Showing first ${limits.max_rows} rows` : '' }}
            </template>
          </p>
          <Table v-if="sqlResult.columns.length > 0">
            <TableHeader>
              <TableRow>
                <TableHead v-for="col in sqlResult.columns" :key="col" class="font-mono">{{ col }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="(row, idx) in sqlResult.rows" :key="idx">
                <TableCell v-for="col in sqlResult.columns" :key="col" class="font-mono text-xs">
                  <span v-if="row[col] === null" class="italic text-muted-foreground">NULL</span>
                  <span v-else>{{ String(row[col]) }}</span>
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </section>

        <AlertDialog :open="writeModeDialogOpen" @update:open="writeModeDialogOpen = $event">
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Enable read-write mode</AlertDialogTitle>
              <AlertDialogDescription>
                Statements can modify or delete data and tables in this database.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel @click="cancelReadWriteMode">Keep read-only</AlertDialogCancel>
              <AlertDialogAction @click="confirmReadWriteMode">Enable read-write</AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </TabsContent>

      <!-- H05: Insights -->
      <TabsContent value="insights" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <h2 class="text-base text-foreground">Insights</h2>
            <p class="text-xs text-muted-foreground">
              Current runtime metrics for this database.
            </p>
          </div>
          <Button variant="outline" size="sm" :disabled="insightsLoading" @click="loadInsights">
            <Spinner v-if="insightsLoading" data-icon="inline-start" />
            <RefreshCw v-else data-icon="inline-start" />
            <span>{{ insightsLoading ? 'Refreshing…' : 'Refresh' }}</span>
          </Button>
        </div>

        <Alert v-if="insightsError" variant="destructive" class="flex flex-wrap items-center justify-between gap-3">
          <AlertDescription class="flex-1">{{ insightsError }}</AlertDescription>
          <Button variant="outline" size="sm" class="shrink-0" :disabled="insightsLoading" @click="loadInsights">
            <Spinner v-if="insightsLoading" data-icon="inline-start" />
            <span>{{ insightsLoading ? 'Retrying…' : 'Retry' }}</span>
          </Button>
        </Alert>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardHeader>
              <CardDescription>Database size</CardDescription>
              <Skeleton v-if="insightsLoading" class="h-7 w-24" />
              <CardTitle v-else class="text-xl tabular-nums">
                {{ insights ? formatMetric(insights.database_size_bytes) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && (!insights || formatMetric(insights.database_size_bytes) === 'Unavailable')" class="text-xs text-muted-foreground">
                Unable to observe right now
              </p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Active connections</CardDescription>
              <Skeleton v-if="insightsLoading" class="h-7 w-16" />
              <CardTitle v-else class="text-xl tabular-nums">
                {{ insights ? formatMetric(insights.active_connections) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && (!insights || formatMetric(insights.active_connections) === 'Unavailable')" class="text-xs text-muted-foreground">
                Unable to observe right now
              </p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Backup status</CardDescription>
              <Skeleton v-if="insightsLoading" class="h-7 w-24" />
              <CardTitle v-else class="text-xl tabular-nums">
                {{ insights ? formatMetric(insights.backup_status) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && (!insights || formatMetric(insights.backup_status) === 'Unavailable')" class="text-xs text-muted-foreground">
                Unable to observe right now
              </p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Replication lag</CardDescription>
              <Skeleton v-if="insightsLoading" class="h-7 w-24" />
              <CardTitle v-else class="text-xl tabular-nums">
                {{ insights ? formatMetric(insights.replication_lag) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && (!insights || formatMetric(insights.replication_lag) === 'Unavailable')" class="text-xs text-muted-foreground">
                Unable to observe right now
              </p>
            </CardHeader>
          </Card>
        </div>

        <section class="flex flex-col gap-3">
          <h2 class="text-base text-foreground">Active sessions</h2>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Application</TableHead>
                <TableHead>State</TableHead>
                <TableHead>Started</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="(sess, idx) in (insights?.sessions ?? [])" :key="idx">
                <TableCell class="font-mono text-xs">{{ sess.application_name || '—' }}</TableCell>
                <TableCell>{{ sess.state }}</TableCell>
                <TableCell class="tabular-nums text-muted-foreground">{{ sess.backend_start ?? '—' }}</TableCell>
              </TableRow>
              <TableRow v-if="!insights || insights.sessions.length === 0">
                <TableCell colspan="3" class="py-6 text-center text-muted-foreground">
                  {{ insightsError ? 'Sessions could not be loaded.' : 'No active sessions right now.' }}
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </section>
      </TabsContent>
    </Tabs>
  </AppLayout>
</template>
