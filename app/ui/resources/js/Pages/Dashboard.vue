<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { formatFullTimestamp, formatRelativeTimestamp, outcomeBadgeMeta } from '@/lib/format'
import { parseApiError } from '@/lib/http'
import { formatPlanLabel } from '@/lib/plan'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import CreateDatabaseDialog from '../Components/CreateDatabaseDialog.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import AppLayout from '../Layouts/AppLayout.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning' | 'destructive'
  description: string
}

interface Founding50Info {
  slot_number: number
  status: string
  benefit_started_at: string | null
  benefit_expires_at: string | null
  badge: BadgeMeta
}

interface AuditItem {
  id: string
  action: string
  target_type: string
  outcome: string
  created_at: string
}

interface SummaryCounts {
  databasesTotal: number
  databasesReady: number
  databasesActivated: number
  membersTotal: number
}

const props = withDefaults(
  defineProps<{
    emailVerified?: boolean
    admissionPaused?: boolean
    founding50: Founding50Info | null
    auditEvents: AuditItem[]
    summary?: SummaryCounts
  }>(),
  {
    emailVerified: false,
    admissionPaused: false,
    summary: () => ({
      databasesTotal: 0,
      databasesReady: 0,
      databasesActivated: 0,
      membersTotal: 1,
    }),
  },
)

const createDialogOpen = ref(false)
const claiming = ref(false)
const resending = ref(false)

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))

const claimFounding50 = async (): Promise<void> => {
  if (claiming.value) return
  claiming.value = true
  try {
    const res = await fetch('/founding50/claim', {
      method: 'POST',
      headers: csrfHeaders({ Accept: 'application/json' }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to claim Founding 20 slot.')
      toast.error(err.message)
      return
    }
    const data = (await res.json()) as { slot_number?: number }
    toast.success(`Claimed Founding 20 slot #${data.slot_number}.`)
    router.reload()
  } catch {
    toast.error('Network error while claiming Founding 20 slot.')
  } finally {
    claiming.value = false
  }
}

const resendVerification = async (): Promise<void> => {
  if (resending.value) return
  resending.value = true
  try {
    const res = await fetch('/email/verification/resend', {
      method: 'POST',
      headers: csrfHeaders({ Accept: 'application/json' }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to resend verification email.')
      toast.error(err.message)
      return
    }
    const data = (await res.json()) as { message?: string }
    toast.success(data.message ?? 'Verification email sent.')
  } catch {
    toast.error('Network error while sending verification email.')
  } finally {
    resending.value = false
  }
}

const onDatabaseCreated = (): void => {
  router.reload()
}
</script>

<template>
  <AppLayout active-nav="dashboard" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <!-- Conditional Status Banners -->
      <Alert v-if="!props.emailVerified">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <AlertDescription>
            Email unverified. Verify your email address via the link sent to your inbox before claiming a Founding 20 slot.
          </AlertDescription>
          <Button variant="outline" size="sm" :disabled="resending" @click="resendVerification">
            <Spinner v-if="resending" data-icon="inline-start" />
            <span>{{ resending ? 'Sending…' : 'Resend email' }}</span>
          </Button>
        </div>
      </Alert>

      <Alert v-if="props.admissionPaused" variant="destructive">
        <AlertDescription>
          Provisioning is temporarily paused by the Admission Gate to protect node capacity. Existing databases remain accessible.
        </AlertDescription>
      </Alert>

      <!-- Page Header -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl tracking-[-0.01em] text-foreground">Dashboard</h1>
          <p class="text-sm text-muted-foreground">Workspace overview, Founding 20 status, and recent audit activity.</p>
        </div>
        <Button @click="createDialogOpen = true">Create database</Button>
      </div>

      <!-- Founding 20 Card -->
      <Card v-if="props.founding50">
        <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2">
              <CardTitle class="text-base tabular-nums">Founding 20 · Slot #{{ props.founding50.slot_number }}</CardTitle>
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
            <CardTitle class="text-base">Founding 20</CardTitle>
            <CardDescription>
              Claim one reserved slot (6 free Pro months starting on your first verified usable database).
            </CardDescription>
          </div>
          <Button
            variant="outline"
            :disabled="!props.emailVerified || claiming"
            @click="claimFounding50"
          >
            <Spinner v-if="claiming" data-icon="inline-start" />
            <span>{{ claiming ? 'Claiming…' : 'Claim Founding 20 slot' }}</span>
          </Button>
        </CardHeader>
      </Card>

      <!-- Summary Cards -->
      <div class="grid gap-4 sm:grid-cols-3">
        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Databases</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.databasesTotal }}</CardTitle>
          </CardHeader>
          <CardContent class="flex items-center justify-between text-xs text-muted-foreground">
            <span class="tabular-nums">{{ props.summary.databasesReady }} ready</span>
            <Link href="/databases" class="text-foreground underline underline-offset-4">View all</Link>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Activated</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.databasesActivated }}</CardTitle>
          </CardHeader>
          <CardContent class="text-xs text-muted-foreground">
            Studio-only activity does not count.
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Team members</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.membersTotal }}</CardTitle>
          </CardHeader>
          <CardContent class="flex items-center justify-between text-xs text-muted-foreground">
            <span>Workspace principals</span>
            <Link href="/members" class="text-foreground underline underline-offset-4">Manage</Link>
          </CardContent>
        </Card>
      </div>

      <!-- Recent Redacted Audit Events (no nested Card) -->
      <section class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-4">
          <div class="flex flex-col gap-1">
            <h2 class="text-base text-foreground">Recent activity</h2>
            <p class="text-sm text-muted-foreground">
              Latest 5 redacted control-plane events. Passwords, SQL, and row data are never stored.
            </p>
          </div>
          <Link href="/activity" class="shrink-0 text-sm text-foreground underline underline-offset-4">
            View all activity
          </Link>
        </div>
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
              <TableCell colspan="4" class="py-6 text-center text-muted-foreground">
                No audit events recorded yet.
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </section>
    </div>

    <CreateDatabaseDialog
      :open="createDialogOpen"
      @update:open="createDialogOpen = $event"
      @created="onDatabaseCreated"
    />
  </AppLayout>
</template>
