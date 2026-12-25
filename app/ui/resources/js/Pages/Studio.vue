<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '../Layouts/AppLayout.vue'
import SqlEditor from '../Components/SqlEditor.vue'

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
const showWriteModeConfirm = ref(false)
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

const planLabel = props.limits.plan === 'founding_50' ? 'Pro · Founding 50' : props.limits.plan === 'pro' ? 'Pro' : 'Free'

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

const selectObject = async (name: string): Promise<void> => {
  selectedTable.value = name
  dropPreview.value = null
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
}

const executeDrop = async (cascade: boolean): Promise<void> => {
  if (!dropPreview.value) return
  error.value = null
  notice.value = null
  const res = await fetch(`${baseUrl}/schema/drop`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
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

const onSqlModeChange = (event: Event): void => {
  const next = (event.target as HTMLSelectElement).value as 'read_only' | 'read_write'
  if (next === 'read_write' && sqlMode.value === 'read_only') {
    ;(event.target as HTMLSelectElement).value = 'read_only'
    showWriteModeConfirm.value = true
    return
  }
  sqlMode.value = next
}

const confirmReadWriteMode = (): void => {
  sqlMode.value = 'read_write'
  showWriteModeConfirm.value = false
}

const cancelReadWriteMode = (): void => {
  sqlMode.value = 'read_only'
  showWriteModeConfirm.value = false
}

const runSql = async (): Promise<void> => {
  if (!sqlText.value.trim() || sqlRunning.value) return
  sqlRunning.value = true
  error.value = null
  try {
    const res = await fetch(`${baseUrl}/sql/execute`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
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
  const res = await fetch(`${baseUrl}/insights`, { headers: { Accept: 'application/json' } })
  const data = (await res.json()) as InsightsPayload & { error?: string }
  if (!res.ok) {
    error.value = data.error ?? 'Unable to load insights.'
    return
  }
  insights.value = data
}

const switchTab = async (tab: TabKey): Promise<void> => {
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
    <div class="flex flex-col gap-6">
      <!-- Authority Mode Tabs -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div
          role="tablist"
          aria-label="Database Studio Authority Modes"
          class="inline-flex items-center gap-1 rounded-[8px] bg-[var(--muted)] p-1"
        >
          <button
            v-for="tab in (['explorer', 'schema', 'data', 'sql', 'insights'] as TabKey[])"
            :key="tab"
            role="tab"
            type="button"
            :aria-selected="activeTab === tab"
            class="rounded-[6px] px-3 py-1.5 text-[13px] capitalize transition-colors"
            :class="
              activeTab === tab
                ? 'bg-[var(--card)] text-[var(--foreground)] shadow-button'
                : 'text-[var(--muted-foreground)] hover:text-[var(--foreground)]'
            "
            @click="switchTab(tab)"
          >
            {{ tab }}
          </button>
        </div>

        <p class="text-[11px] tabular-nums text-[var(--muted-foreground)]">
          Timeout {{ (limits.statement_timeout_ms / 1000).toFixed(0) }}s · Max {{ limits.max_rows }} rows · Studio excluded from Activation
        </p>
      </div>

      <div
        v-if="error"
        role="alert"
        class="rounded-[8px] border border-[var(--destructive)] bg-[var(--card)] px-4 py-3 text-[13px] text-[var(--destructive)]"
      >
        {{ error }}
      </div>

      <div
        v-if="notice"
        class="rounded-[8px] bg-[var(--vega-positive-bg)] px-4 py-3 text-[13px] text-[var(--vega-positive-fg)]"
      >
        {{ notice }}
      </div>

      <!-- H01: Explorer -->
      <section v-if="activeTab === 'explorer'" class="grid gap-4 lg:grid-cols-[280px_1fr]">
        <div class="vega-surface flex flex-col gap-3 p-4">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-[16px]">Objects</h2>
            <select
              v-model="selectedSchema"
              class="field-surface rounded-[6px] px-2 py-1 text-[12px]"
              aria-label="Schema"
              @change="loadObjects"
            >
              <option v-for="s in schemas" :key="s" :value="s">{{ s }}</option>
            </select>
          </div>
          <p v-if="objects.length === 0" class="text-[13px] text-[var(--muted-foreground)]">
            No tables or views in this schema yet.
          </p>
          <ul v-else class="flex flex-col gap-1">
            <li v-for="obj in objects" :key="obj.name">
              <button
                type="button"
                class="flex w-full items-center justify-between rounded-[6px] px-2.5 py-1.5 text-left text-[13px] hover:bg-[var(--accent)]"
                :class="selectedTable === obj.name ? 'bg-[var(--muted)]' : ''"
                @click="selectObject(obj.name)"
              >
                <span class="truncate font-mono text-[12px]">{{ obj.name }}</span>
                <span class="text-[11px] text-[var(--muted-foreground)]">{{ obj.type }}</span>
              </button>
            </li>
          </ul>
        </div>

        <div class="vega-surface flex flex-col gap-4 p-6">
          <div v-if="!tableDetails" class="text-[13px] text-[var(--muted-foreground)]">
            Select a table or view to inspect its columns, indexes, and constraints.
          </div>
          <template v-else>
            <div class="flex items-center justify-between gap-4">
              <h2 class="font-mono text-[16px]">{{ selectedSchema }}.{{ selectedTable }}</h2>
              <div class="flex items-center gap-2">
                <button type="button" class="vega-btn-secondary" @click="switchTab('data')">Browse rows</button>
                <button type="button" class="vega-btn-secondary" @click="switchTab('schema')">Manage schema</button>
              </div>
            </div>
            <div class="overflow-x-auto rounded-[8px] shadow-table">
              <table class="w-full text-left text-[13px]">
                <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
                  <tr>
                    <th class="px-3 py-2">Column</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Nullable</th>
                    <th class="px-3 py-2">Default</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="col in tableDetails.columns" :key="col.name" class="border-t border-[var(--border)]">
                    <td class="px-3 py-2 font-mono text-[12px]">
                      {{ col.name }}
                      <span v-if="col.is_primary_key" class="ml-1 text-[11px] text-[var(--muted-foreground)]">PK</span>
                    </td>
                    <td class="px-3 py-2 font-mono text-[12px] text-[var(--muted-foreground)]">{{ col.data_type }}</td>
                    <td class="px-3 py-2">{{ col.nullable ? 'Yes' : 'No' }}</td>
                    <td class="px-3 py-2 font-mono text-[12px] text-[var(--muted-foreground)]">{{ col.default ?? '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
              <div class="flex flex-col gap-2">
                <h3 class="text-[13px] text-[var(--muted-foreground)]">Indexes ({{ tableDetails.indexes.length }})</h3>
                <ul v-if="tableDetails.indexes.length > 0" class="flex flex-col gap-1.5">
                  <li v-for="idx in tableDetails.indexes" :key="idx.name" class="rounded-[6px] bg-[var(--muted)] px-3 py-2 text-[12px]">
                    <span class="font-mono">{{ idx.name }}</span>
                    <span class="ml-2 text-[11px] text-[var(--muted-foreground)]">
                      {{ idx.is_primary ? 'primary' : idx.is_unique ? 'unique' : 'index' }} ({{ idx.columns.join(', ') }})
                    </span>
                  </li>
                </ul>
                <p v-else class="text-[12px] text-[var(--muted-foreground)]">No indexes.</p>
              </div>
              <div class="flex flex-col gap-2">
                <h3 class="text-[13px] text-[var(--muted-foreground)]">Constraints ({{ tableDetails.constraints.length }})</h3>
                <ul v-if="tableDetails.constraints.length > 0" class="flex flex-col gap-1.5">
                  <li v-for="con in tableDetails.constraints" :key="con.name" class="rounded-[6px] bg-[var(--muted)] px-3 py-2 text-[12px]">
                    <div class="font-mono">{{ con.name }}</div>
                    <div class="text-[11px] text-[var(--muted-foreground)]">{{ con.type }} · {{ con.definition }}</div>
                  </li>
                </ul>
                <p v-else class="text-[12px] text-[var(--muted-foreground)]">No constraints.</p>
              </div>
            </div>
          </template>
        </div>
      </section>

      <!-- H02: Schema -->
      <section v-if="activeTab === 'schema'" class="vega-surface flex flex-col gap-4 p-6">
        <div class="flex items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <h2 class="text-[16px]">Schema changes</h2>
            <p class="text-[13px] text-[var(--muted-foreground)]">
              Changes default to RESTRICT. Preview dependencies before removing any table.
            </p>
          </div>
          <button
            v-if="selectedTable"
            type="button"
            class="vega-btn-secondary"
            @click="previewDrop(selectedTable)"
          >
            Preview drop {{ selectedTable }}
          </button>
        </div>

        <p v-if="!selectedTable" class="text-[13px] text-[var(--muted-foreground)]">
          Select a table in Explorer first to preview structural impact.
        </p>

        <div
          v-if="dropPreview"
          role="dialog"
          aria-modal="true"
          aria-labelledby="drop-preview-title"
          class="fixed inset-0 flex items-center justify-center bg-black/30 p-4 backdrop-blur-[2px]"
        >
          <div class="flex w-full max-w-[480px] flex-col gap-4 rounded-[8px] bg-[var(--card)] p-5 shadow-modal">
            <h3 id="drop-preview-title" class="text-[16px]">
              Drop table <span class="font-mono">{{ dropPreview.schema }}.{{ dropPreview.table }}</span>
            </h3>
            <p class="text-[13px] text-[var(--muted-foreground)]">
              This action removes the table from generation {{ database.generation }}.
              Referencing foreign keys: <span class="tabular-nums">{{ dropPreview.referencing_foreign_keys.length }}</span>.
              Referencing views: <span class="tabular-nums">{{ dropPreview.referencing_views.length }}</span>.
            </p>
            <label v-if="dropPreview.has_dependencies" class="flex items-center gap-2 text-[13px]">
              <input v-model="confirmCascade" type="checkbox" />
              I understand cascading drop will remove dependent objects.
            </label>
            <div class="flex justify-end gap-2">
              <button type="button" class="vega-btn-secondary" @click="dropPreview = null">Cancel</button>
              <button
                v-if="!dropPreview.has_dependencies"
                type="button"
                class="rounded-[6px] bg-[var(--destructive)] px-3 py-2 text-[13px] text-white"
                @click="executeDrop(false)"
              >
                Drop table (RESTRICT)
              </button>
              <button
                v-else
                type="button"
                class="rounded-[6px] bg-[var(--destructive)] px-3 py-2 text-[13px] text-white disabled:opacity-50"
                :disabled="!confirmCascade"
                @click="executeDrop(true)"
              >
                Confirm drop (CASCADE)
              </button>
            </div>
          </div>
        </div>
      </section>

      <!-- H03: Data -->
      <section v-if="activeTab === 'data'" class="vega-surface flex flex-col gap-4 p-6">
        <div v-if="!selectedTable" class="text-[13px] text-[var(--muted-foreground)]">
          Select a table in Explorer first to browse its rows.
        </div>
        <template v-else-if="dataRows">
          <div class="flex items-center justify-between gap-4">
            <h2 class="font-mono text-[16px]">{{ selectedSchema }}.{{ selectedTable }}</h2>
            <span class="text-[11px] tabular-nums text-[var(--muted-foreground)]">
              {{ dataRows.rows.length }} row(s){{ dataRows.truncated ? ' (truncated)' : '' }}
            </span>
          </div>
          <div
            v-if="dataRows.read_only"
            class="rounded-[8px] bg-[var(--vega-warning-bg)] px-4 py-2 text-[13px] text-[var(--vega-warning-fg)]"
          >
            Read-only: no verified unique row key on this table.
          </div>
          <div class="overflow-x-auto rounded-[8px] shadow-table">
            <table class="w-full text-left text-[13px]">
              <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
                <tr>
                  <th v-for="col in dataRows.columns" :key="col" class="px-3 py-2 font-mono">{{ col }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in dataRows.rows" :key="idx" class="border-t border-[var(--border)]">
                  <td v-for="col in dataRows.columns" :key="col" class="px-3 py-2 font-mono text-[12px]">
                    <span v-if="row[col] === null" class="text-[var(--muted-foreground)]">NULL</span>
                    <span v-else>{{ String(row[col]) }}</span>
                  </td>
                </tr>
                <tr v-if="dataRows.rows.length === 0">
                  <td :colspan="Math.max(1, dataRows.columns.length)" class="px-3 py-4 text-[var(--muted-foreground)]">
                    No rows returned.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </section>

      <!-- H04: SQL (CodeMirror 6) -->
      <section v-if="activeTab === 'sql'" class="vega-surface flex flex-col gap-4 p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex items-center gap-2">
            <h2 class="text-[16px]">SQL workspace</h2>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px]"
              :class="
                sqlMode === 'read_only'
                  ? 'bg-[var(--vega-positive-bg)] text-[var(--vega-positive-fg)]'
                  : 'bg-[var(--vega-warning-bg)] text-[var(--vega-warning-fg)]'
              "
            >
              {{ sqlMode === 'read_only' ? 'Read-only' : 'Read-write' }}
            </span>
          </div>
          <div class="flex items-center gap-2">
            <select :value="sqlMode" class="field-surface rounded-[6px] px-2.5 py-1.5 text-[13px]" aria-label="Execution mode" @change="onSqlModeChange">
              <option value="read_only">Read-only</option>
              <option value="read_write">Read-write</option>
            </select>
            <button type="button" class="vega-btn-primary" :disabled="sqlRunning" @click="runSql">
              {{ sqlRunning ? 'Running…' : 'Run query' }}
            </button>
          </div>
        </div>

        <div
          v-if="sqlMode === 'read_write'"
          class="rounded-[8px] bg-[var(--vega-warning-bg)] px-4 py-2 text-[13px] text-[var(--vega-warning-fg)]"
        >
          Read-write mode active. Mutations execute directly on generation {{ database.generation }}.
        </div>

        <div
          v-if="showWriteModeConfirm"
          role="dialog"
          aria-modal="true"
          aria-labelledby="write-mode-title"
          class="fixed inset-0 flex items-center justify-center bg-black/30 p-4 backdrop-blur-[2px]"
        >
          <div class="flex w-full max-w-[440px] flex-col gap-4 rounded-[8px] bg-[var(--card)] p-5 shadow-modal">
            <h3 id="write-mode-title" class="text-[16px]">Enable read-write mode</h3>
            <p class="text-[13px] text-[var(--muted-foreground)]">
              Statements will run without SET TRANSACTION READ ONLY and can mutate or drop objects in generation {{ database.generation }}.
            </p>
            <div class="flex justify-end gap-2">
              <button type="button" class="vega-btn-secondary" @click="cancelReadWriteMode">Keep read-only</button>
              <button type="button" class="vega-btn-primary" @click="confirmReadWriteMode">Enable read-write</button>
            </div>
          </div>
        </div>

        <SqlEditor v-model="sqlText" @run="runSql" />

        <div v-if="sqlResult" class="flex flex-col gap-2">
          <p class="text-[11px] tabular-nums text-[var(--muted-foreground)]">
            {{ sqlResult.row_count }} row(s) · {{ sqlResult.duration_ms }}ms{{ sqlResult.truncated ? ' · truncated' : '' }} · sha256 {{ sqlResult.statement_sha256.slice(0, 12) }}
          </p>
          <div v-if="sqlResult.columns.length > 0" class="overflow-x-auto rounded-[8px] shadow-table">
            <table class="w-full text-left text-[13px]">
              <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
                <tr>
                  <th v-for="col in sqlResult.columns" :key="col" class="px-3 py-2 font-mono">{{ col }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in sqlResult.rows" :key="idx" class="border-t border-[var(--border)]">
                  <td v-for="col in sqlResult.columns" :key="col" class="px-3 py-2 font-mono text-[12px]">
                    <span v-if="row[col] === null" class="text-[var(--muted-foreground)]">NULL</span>
                    <span v-else>{{ String(row[col]) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- H05: Insights -->
      <section v-if="activeTab === 'insights'" class="flex flex-col gap-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div class="vega-surface flex flex-col gap-1 p-6">
            <span class="text-[11px] text-[var(--muted-foreground)]">Database size</span>
            <span class="text-[24px] tracking-[-0.01em] tabular-nums">
              {{ insights ? formatMetric(insights.database_size_bytes) : 'Loading…' }}
            </span>
          </div>
          <div class="vega-surface flex flex-col gap-1 p-6">
            <span class="text-[11px] text-[var(--muted-foreground)]">Active connections</span>
            <span class="text-[24px] tracking-[-0.01em] tabular-nums">
              {{ insights ? formatMetric(insights.active_connections) : 'Loading…' }}
            </span>
          </div>
          <div class="vega-surface flex flex-col gap-1 p-6">
            <span class="text-[11px] text-[var(--muted-foreground)]">Backup status</span>
            <span class="text-[24px] tracking-[-0.01em] tabular-nums">
              {{ insights ? formatMetric(insights.backup_status) : 'Loading…' }}
            </span>
          </div>
          <div class="vega-surface flex flex-col gap-1 p-6">
            <span class="text-[11px] text-[var(--muted-foreground)]">Replication lag</span>
            <span class="text-[24px] tracking-[-0.01em] tabular-nums">
              {{ insights ? formatMetric(insights.replication_lag) : 'Loading…' }}
            </span>
          </div>
        </div>

        <div class="vega-surface flex flex-col gap-3 p-6">
          <h2 class="text-[16px]">Active sessions (scoped)</h2>
          <div class="overflow-x-auto rounded-[8px] shadow-table">
            <table class="w-full text-left text-[13px]">
              <thead class="bg-[var(--muted)] text-[11px] text-[var(--muted-foreground)]">
                <tr>
                  <th class="px-3 py-2">Application</th>
                  <th class="px-3 py-2">State</th>
                  <th class="px-3 py-2">Started</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(sess, idx) in (insights?.sessions ?? [])" :key="idx" class="border-t border-[var(--border)]">
                  <td class="px-3 py-2 font-mono text-[12px]">{{ sess.application_name || '—' }}</td>
                  <td class="px-3 py-2">{{ sess.state }}</td>
                  <td class="px-3 py-2 tabular-nums text-[var(--muted-foreground)]">{{ sess.backend_start ?? '—' }}</td>
                </tr>
                <tr v-if="!insights || insights.sessions.length === 0">
                  <td colspan="3" class="px-3 py-4 text-[var(--muted-foreground)]">No other active sessions.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  </AppLayout>
</template>
