<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { CheckCircle2, Circle } from '@lucide/vue'
import { computed, ref } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
import { formatPlanLabel } from '@/lib/plan'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'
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
const resendSent = ref(false)

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))
const isFirstTime = computed(() => props.summary.databasesTotal === 0)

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
  if (resending.value || resendSent.value) return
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
    resendSent.value = true
    toast.success(data.message ?? 'Verification email sent.')
  } catch {
    toast.error('Network error while sending verification email.')
  } finally {
    resending.value = false
  }
}
</script>

<template>
  <AppLayout active-nav="dashboard" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <Alert v-if="props.admissionPaused" variant="destructive">
        <AlertDescription>
          New database creation is temporarily paused. Existing databases keep running.
        </AlertDescription>
      </Alert>

      <!-- Page Header -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl tracking-[-0.01em] text-foreground">Dashboard</h1>
          <p class="text-sm text-muted-foreground">
            {{ isFirstTime ? 'Get your first PostgreSQL 16 database running in three quick steps.' : 'Your workspace overview.' }}
          </p>
        </div>
        <Button v-if="!isFirstTime" :disabled="props.admissionPaused" @click="createDialogOpen = true">
          Create database
        </Button>
      </div>

      <!-- First-Time Guided Checklist -->
      <Card v-if="isFirstTime">
        <CardHeader>
          <CardTitle class="text-base">Getting started</CardTitle>
          <CardDescription>Complete these steps to launch and connect your first database.</CardDescription>
        </CardHeader>
        <CardContent class="flex flex-col divide-y-[0.5px] divide-border">
          <!-- Step 1: Verify email -->
          <div class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-0">
            <div class="flex items-start gap-3">
              <CheckCircle2 v-if="props.emailVerified" class="mt-0.5 size-4 shrink-0 text-success" />
              <Circle v-else class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
              <div class="flex flex-col gap-0.5">
                <span class="text-sm text-foreground">1. Verify your email</span>
                <span class="text-xs text-muted-foreground">
                  {{ props.emailVerified ? 'Email address confirmed.' : 'Open the verification link we sent to your inbox.' }}
                </span>
              </div>
            </div>
            <Button
              v-if="!props.emailVerified"
              variant="outline"
              size="sm"
              :disabled="resending || resendSent"
              @click="resendVerification"
            >
              <Spinner v-if="resending" data-icon="inline-start" />
              <span>{{ resending ? 'Sending…' : resendSent ? 'Email sent' : 'Resend email' }}</span>
            </Button>
          </div>

          <!-- Step 2: Claim Founding 20 -->
          <div class="flex flex-wrap items-center justify-between gap-3 py-4">
            <div class="flex items-start gap-3">
              <CheckCircle2 v-if="props.founding50" class="mt-0.5 size-4 shrink-0 text-success" />
              <Circle v-else class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
              <div class="flex flex-col gap-0.5">
                <span class="text-sm text-foreground">
                  2. Claim Founding 20 slot
                  <span v-if="props.founding50" class="ml-1 tabular-nums text-muted-foreground">(#{{ props.founding50.slot_number }})</span>
                </span>
                <span class="text-xs text-muted-foreground">
                  {{
                    props.founding50
                      ? '6 free Pro months unlocked once your first database is ready. No auto-charge.'
                      : props.emailVerified
                        ? 'Optional 6 free Pro months starting on your first ready database. No auto-charge.'
                        : 'Verify your email first to unlock 6 free Pro months. No auto-charge.'
                  }}
                </span>
              </div>
            </div>
            <Button
              v-if="!props.founding50"
              variant="outline"
              size="sm"
              :disabled="!props.emailVerified || claiming"
              @click="claimFounding50"
            >
              <Spinner v-if="claiming" data-icon="inline-start" />
              <span>{{ claiming ? 'Claiming…' : 'Claim slot' }}</span>
            </Button>
          </div>

          <!-- Step 3: Create database -->
          <div class="flex flex-wrap items-center justify-between gap-3 py-4 last:pb-0">
            <div class="flex items-start gap-3">
              <Circle class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
              <div class="flex flex-col gap-0.5">
                <span class="text-sm text-foreground">3. Create your first PostgreSQL database</span>
                <span class="text-xs text-muted-foreground">
                  Ready in seconds with a one-time password and ready-to-use connection string.
                </span>
              </div>
            </div>
            <Button size="sm" :disabled="props.admissionPaused" @click="createDialogOpen = true">
              Create database
            </Button>
          </div>
        </CardContent>
      </Card>

      <!-- Returning User Status & Founding 20 -->
      <template v-else>
        <Alert v-if="!props.emailVerified" variant="warning" class="flex flex-wrap items-center justify-between gap-3">
          <AlertDescription class="flex-1">
            Email unverified. Verify your email address via the link sent to your inbox to unlock Founding 20.
          </AlertDescription>
          <Button variant="outline" size="sm" class="shrink-0" :disabled="resending || resendSent" @click="resendVerification">
            <Spinner v-if="resending" data-icon="inline-start" />
            <span>{{ resending ? 'Sending…' : resendSent ? 'Email sent' : 'Resend email' }}</span>
          </Button>
        </Alert>

        <Alert v-else-if="!props.founding50" variant="info" class="flex flex-wrap items-center justify-between gap-3">
          <AlertDescription class="flex-1">
            Claim your Founding 20 slot to unlock 6 free Pro months with no auto-charge.
          </AlertDescription>
          <Button variant="outline" size="sm" class="shrink-0" :disabled="claiming" @click="claimFounding50">
            <Spinner v-if="claiming" data-icon="inline-start" />
            <span>{{ claiming ? 'Claiming…' : 'Claim slot' }}</span>
          </Button>
        </Alert>

        <Card v-if="props.founding50">
          <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-4">
            <div class="flex flex-col gap-1">
              <div class="flex items-center gap-2">
                <CardTitle class="text-base tabular-nums">Founding 20 · Slot #{{ props.founding50.slot_number }}</CardTitle>
                <StatusBadge :badge="props.founding50.badge" />
              </div>
              <CardDescription>
                6 free Pro months start on your first ready database. No auto-charge.
              </CardDescription>
            </div>
          </CardHeader>
        </Card>
      </template>

      <!-- Quiet Summary Strip -->
      <div class="grid gap-4 sm:grid-cols-3">
        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Databases</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.databasesTotal }}</CardTitle>
          </CardHeader>
          <CardContent class="flex-row items-center justify-between text-xs text-muted-foreground">
            <span class="tabular-nums">{{ props.summary.databasesReady }} ready</span>
            <Link href="/databases" class="text-foreground link-underline">View all</Link>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Connected</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.databasesActivated }}</CardTitle>
          </CardHeader>
          <CardContent class="text-xs text-muted-foreground">
            Databases with an active app connection.
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="pb-2">
            <CardDescription>Members</CardDescription>
            <CardTitle class="text-2xl tabular-nums">{{ props.summary.membersTotal }}</CardTitle>
          </CardHeader>
          <CardContent class="flex-row items-center justify-between text-xs text-muted-foreground">
            <span>Workspace collaborators</span>
            <Link href="/members" class="text-foreground link-underline">Manage</Link>
          </CardContent>
        </Card>
      </div>
    </div>

    <CreateDatabaseDialog
      :open="createDialogOpen"
      @update:open="createDialogOpen = $event"
      @created="router.reload()"
    />
  </AppLayout>
</template>
