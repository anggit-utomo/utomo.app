<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'
import { formatFullTimestamp, formatRelativeTimestamp, outcomeBadgeMeta } from '@/lib/format'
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
import StatusBadge from '../../Components/StatusBadge.vue'
import AppLayout from '../../Layouts/AppLayout.vue'

interface AuditItem {
  id: string
  action: string
  target_type: string
  outcome: string
  created_at: string
}

const props = defineProps<{
  founding50: { slot_number: number; status: string } | null
  auditEvents: AuditItem[]
  filters: {
    outcome: string
    action: string
  }
  pagination: {
    currentPage: number
    lastPage: number
    perPage: number
    total: number
  }
}>()

const outcome = ref(props.filters.outcome || 'all')
const action = ref(props.filters.action || '')
const rateLimitError = ref<string | null>(null)

const offInvalid = router.on('invalid', (event) => {
  if (event.detail.response.status === 429) {
    event.preventDefault()
    rateLimitError.value = 'Too many requests. Please wait a moment and try again.'
  }
})
onBeforeUnmount(() => offInvalid())

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))

const applyFilters = (page = 1): void => {
  rateLimitError.value = null
  const params: Record<string, string | number> = { page }
  if (outcome.value && outcome.value !== 'all') params.outcome = outcome.value
  if (action.value.trim()) params.action = action.value.trim()
  router.get('/activity', params, { preserveState: true, replace: true })
}

const resetFilters = (): void => {
  rateLimitError.value = null
  outcome.value = 'all'
  action.value = ''
  router.get('/activity', {}, { preserveState: true, replace: true })
}
</script>

<template>
  <AppLayout active-nav="activity" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <div class="flex flex-col gap-1">
        <h1 class="text-2xl tracking-[-0.01em] text-foreground">Activity</h1>
        <p class="text-sm text-muted-foreground">
          Recent workspace events. Passwords and query data are never logged.
        </p>
      </div>

      <Alert v-if="rateLimitError" variant="warning">
        <AlertDescription>{{ rateLimitError }}</AlertDescription>
      </Alert>

      <!-- Filter Row -->
      <form class="flex flex-wrap items-center gap-3" @submit.prevent="applyFilters(1)">
        <Input
          v-model="action"
          type="search"
          aria-label="Filter by action"
          placeholder="Filter by action…"
          class="max-w-xs"
        />
        <Select v-model="outcome" @update:model-value="applyFilters(1)">
          <SelectTrigger class="w-[160px]">
            <SelectValue placeholder="Outcome" />
          </SelectTrigger>
          <SelectContent>
            <SelectGroup>
              <SelectItem value="all">All outcomes</SelectItem>
              <SelectItem value="succeeded">Succeeded</SelectItem>
              <SelectItem value="denied">Denied</SelectItem>
              <SelectItem value="failed">Failed</SelectItem>
            </SelectGroup>
          </SelectContent>
        </Select>
        <Button type="submit" variant="outline" size="sm">Apply</Button>
        <Button
          v-if="outcome !== 'all' || action.trim() !== ''"
          type="button"
          variant="ghost"
          size="sm"
          @click="resetFilters"
        >
          Reset
        </Button>
      </form>

      <!-- Table directly on page ground -->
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
            <TableCell>
              <StatusBadge :badge="outcomeBadgeMeta(event.outcome)" />
            </TableCell>
            <TableCell class="tabular-nums text-muted-foreground" :title="formatFullTimestamp(event.created_at)">
              {{ formatRelativeTimestamp(event.created_at) }}
            </TableCell>
          </TableRow>
          <TableRow v-if="props.auditEvents.length === 0">
            <TableCell colspan="4" class="py-10 text-center">
              <div class="flex flex-col items-center gap-3">
                <p class="text-sm text-muted-foreground">
                  {{
                    outcome !== 'all' || action.trim() !== ''
                      ? 'No events match the current filters.'
                      : 'No activity recorded yet.'
                  }}
                </p>
                <Button
                  v-if="outcome !== 'all' || action.trim() !== ''"
                  variant="outline"
                  size="sm"
                  @click="resetFilters"
                >
                  Reset filters
                </Button>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>

      <!-- Pagination outside table surface -->
      <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground">
        <span class="tabular-nums">
          Page {{ props.pagination.currentPage }} of {{ props.pagination.lastPage }} · {{ props.pagination.total }} total events
        </span>
        <div class="flex items-center gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="props.pagination.currentPage <= 1"
            @click="applyFilters(props.pagination.currentPage - 1)"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="props.pagination.currentPage >= props.pagination.lastPage"
            @click="applyFilters(props.pagination.currentPage + 1)"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
