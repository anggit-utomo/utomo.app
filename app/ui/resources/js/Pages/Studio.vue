<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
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
import { Label } from '@/components/ui/label'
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
import { Tabs, TabsContent } from '@/components/ui/tabs'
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
const studioTabs: Array<{ key: TabKey; label: string }> = [
  { key: 'explorer', label: 'Explorer' },
  { key: 'schema', label: 'Schema' },
  { key: 'data', label: 'Data' },
  { key: 'sql', label: 'SQL' },
  { key: 'insights', label: 'Insights' },
]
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

const loadObjects = async (): Promise<void> => {
  error.value = null
  const res = await fetch(`${baseUrl}/explorer/objects?schema=${encodeURIComponent(selectedSchema.value)}`, {
    headers: { Accept: 'application/json' },
  })
  const data = (await res.json()) as { objects?: Array<{ name: string; type: string }>; error?: string }
  if (!res.ok) {
    error.value = data.error ?? 'Unable to load objects.'
    return
  }
  objects.value = data.objects ?? []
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
    return metric.reason ? `${metric.state} (${metric.reason})` : metric.state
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
    <template #context-bar>
      <div
        role="tablist"
        aria-label="Database Studio modes"
        class="inline-flex h-8 w-fit items-center justify-center rounded-lg bg-muted p-[3px] text-muted-foreground"
      >
        <button
          v-for="tab in studioTabs"
          :key="tab.key"
          type="button"
          role="tab"
          :aria-selected="activeTab === tab.key"
          class="inline-flex h-full items-center justify-center rounded-md px-2.5 text-xs font-medium whitespace-nowrap transition-[color,background-color,box-shadow] duration-150 ease-out outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
          :class="
            activeTab === tab.key
              ? 'bg-secondary text-foreground shadow-button'
              : 'text-muted-foreground hover:text-foreground'
          "
          @click="onTabChange(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>

      <p class="hidden text-xs tabular-nums text-muted-foreground lg:block">
        {{ sqlMode === 'read_only' ? 'Read-only' : 'Read-write' }} · Timeout {{ (limits.statement_timeout_ms / 1000).toFixed(0) }}s · Max {{ limits.max_rows }} rows
      </p>
    </template>

    <Tabs :model-value="activeTab" class="flex flex-col gap-6" @update:model-value="onTabChange">
      <Alert v-if="error" variant="destructive">
        <AlertDescription>{{ error }}</AlertDescription>
      </Alert>

      <Alert v-if="notice">
        <AlertDescription>{{ notice }}</AlertDescription>
      </Alert>

      <!-- H01: Explorer -->
      <TabsContent value="explorer" class="grid gap-4 lg:grid-cols-[280px_1fr]">
        <Card>
          <CardHeader class="flex flex-row items-center justify-between gap-2">
            <CardTitle class="text-base">Objects</CardTitle>
            <Select :model-value="selectedSchema" @update:model-value="selectSchema">
              <SelectTrigger class="w-[130px]" aria-label="Schema">
                <SelectValue placeholder="Schema" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem v-for="s in schemas" :key="s" :value="s">{{ s }}</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </CardHeader>
          <CardContent class="flex flex-col gap-1">
            <p v-if="objects.length === 0" class="text-sm text-muted-foreground">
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

        <Card>
          <CardHeader v-if="tableDetails" class="flex flex-row flex-wrap items-center justify-between gap-4">
            <CardTitle class="font-mono text-base">{{ selectedSchema }}.{{ selectedTable }}</CardTitle>
            <div class="flex items-center gap-2">
              <Button variant="outline" size="sm" @click="onTabChange('data')">Browse rows</Button>
              <Button variant="outline" size="sm" @click="onTabChange('schema')">Manage schema</Button>
            </div>
          </CardHeader>
          <CardContent class="flex flex-col gap-6">
            <p v-if="!tableDetails" class="text-sm text-muted-foreground">
              Select a table or view to inspect its columns, indexes, and constraints.
            </p>
            <template v-else>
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
                      <span class="font-mono">{{ idx.name }}</span>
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
                      <div class="font-mono">{{ con.name }}</div>
                      <div class="text-muted-foreground">{{ con.type }} · {{ con.definition }}</div>
                    </div>
                  </div>
                  <p v-else class="text-xs text-muted-foreground">No constraints.</p>
                </div>
              </div>
            </template>
          </CardContent>
        </Card>
      </TabsContent>

      <!-- H02: Schema -->
      <TabsContent value="schema">
        <Card>
          <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
              <CardTitle class="text-base">Schema changes</CardTitle>
              <CardDescription>Changes default to RESTRICT. Preview dependencies before removing any table.</CardDescription>
            </div>
            <Button v-if="selectedTable" variant="outline" @click="previewDrop(selectedTable)">
              Preview drop {{ selectedTable }}
            </Button>
          </CardHeader>
          <CardContent>
            <p v-if="!selectedTable" class="text-sm text-muted-foreground">
              Select a table in Explorer first to preview structural impact.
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
                This removes the table from generation {{ database.generation }}.
                Referencing foreign keys: {{ dropPreview.referencing_foreign_keys.length }}.
                Referencing views: {{ dropPreview.referencing_views.length }}.
              </AlertDialogDescription>
            </AlertDialogHeader>
            <div v-if="dropPreview.has_dependencies" class="flex items-center gap-2">
              <Checkbox id="confirm-cascade" v-model="confirmCascade" />
              <Label for="confirm-cascade" class="text-sm">
                I understand cascading drop will remove dependent objects.
              </Label>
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
      <TabsContent value="data">
        <Card>
          <CardHeader v-if="selectedTable && dataRows" class="flex flex-row items-center justify-between gap-4">
            <CardTitle class="font-mono text-base">{{ selectedSchema }}.{{ selectedTable }}</CardTitle>
            <span class="text-xs tabular-nums text-muted-foreground">
              {{ dataRows.rows.length }} row(s){{ dataRows.truncated ? ' (truncated)' : '' }}
            </span>
          </CardHeader>
          <CardContent class="flex flex-col gap-4">
            <p v-if="!selectedTable" class="text-sm text-muted-foreground">
              Select a table in Explorer first to browse its rows.
            </p>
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
                      <span v-if="row[col] === null" class="text-muted-foreground">NULL</span>
                      <span v-else>{{ String(row[col]) }}</span>
                    </TableCell>
                  </TableRow>
                  <TableRow v-if="dataRows.rows.length === 0">
                    <TableCell :colspan="Math.max(1, dataRows.columns.length)" class="text-muted-foreground">
                      No rows returned.
                    </TableCell>
                  </TableRow>
                </TableBody>
              </Table>
            </template>
          </CardContent>
        </Card>
      </TabsContent>

      <!-- H04: SQL (CodeMirror 6) -->
      <TabsContent value="sql">
        <Card>
          <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
              <CardTitle class="text-base">SQL workspace</CardTitle>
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
          <CardContent class="flex flex-col gap-4">
            <Alert v-if="sqlMode === 'read_write'" variant="warning">
              <AlertDescription>
                Read-write mode active. Mutations execute directly on generation {{ database.generation }}.
              </AlertDescription>
            </Alert>

            <SqlEditor v-model="sqlText" @run="runSql" />

            <div v-if="sqlResult" class="flex flex-col gap-2">
              <p class="text-xs tabular-nums text-muted-foreground">
                {{ sqlResult.row_count }} row(s) · {{ sqlResult.duration_ms }}ms{{ sqlResult.truncated ? ' · truncated' : '' }} · sha256 {{ sqlResult.statement_sha256.slice(0, 12) }}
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
                      <span v-if="row[col] === null" class="text-muted-foreground">NULL</span>
                      <span v-else>{{ String(row[col]) }}</span>
                    </TableCell>
                  </TableRow>
                </TableBody>
              </Table>
            </div>
          </CardContent>
        </Card>

        <AlertDialog :open="writeModeDialogOpen" @update:open="writeModeDialogOpen = $event">
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Enable read-write mode</AlertDialogTitle>
              <AlertDialogDescription>
                Statements will run without SET TRANSACTION READ ONLY and can mutate or drop objects in generation {{ database.generation }}.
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
              <CardTitle class="text-xl tabular-nums">
                {{ insightsLoading ? 'Loading…' : insights ? formatMetric(insights.database_size_bytes) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && !insights" class="text-xs text-muted-foreground">Unable to observe right now</p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Active connections</CardDescription>
              <CardTitle class="text-xl tabular-nums">
                {{ insightsLoading ? 'Loading…' : insights ? formatMetric(insights.active_connections) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && !insights" class="text-xs text-muted-foreground">Unable to observe right now</p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Backup status</CardDescription>
              <CardTitle class="text-xl tabular-nums">
                {{ insightsLoading ? 'Loading…' : insights ? formatMetric(insights.backup_status) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && !insights" class="text-xs text-muted-foreground">Unable to observe right now</p>
            </CardHeader>
          </Card>
          <Card>
            <CardHeader>
              <CardDescription>Replication lag</CardDescription>
              <CardTitle class="text-xl tabular-nums">
                {{ insightsLoading ? 'Loading…' : insights ? formatMetric(insights.replication_lag) : 'Unavailable' }}
              </CardTitle>
              <p v-if="!insightsLoading && !insights" class="text-xs text-muted-foreground">Unable to observe right now</p>
            </CardHeader>
          </Card>
        </div>

        <section class="flex flex-col gap-3">
          <h2 class="text-base text-foreground">Active sessions (scoped)</h2>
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
                  {{ insightsError ? 'Sessions could not be loaded.' : 'No other active sessions.' }}
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </section>
      </TabsContent>
    </Tabs>
  </AppLayout>
</template>
