<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'

interface CredentialConnection {
  host: string
  port: number
  database: string
  role: string
  sslMode: string
}

export interface ReadyCredentialPayload {
  revealOnce: true
  databaseResourceId: string
  logicalName?: string
  version: number
  oneTimePassword: string
  notice: string
  connection?: CredentialConnection | null
}

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  created: [payload: { status?: string; logicalName: string; id?: string }]
  ready: [credential: ReadyCredentialPayload]
}>()

const logicalName = ref('')
const submitting = ref(false)
const polling = ref(false)
const statusLabel = ref('')
const errorMessage = ref<string | null>(null)
const errorKind = ref<string | null>(null)
let pollTimer: ReturnType<typeof setInterval> | null = null

const stopPolling = (): void => {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  polling.value = false
  statusLabel.value = ''
}

onBeforeUnmount(stopPolling)

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      errorMessage.value = null
      errorKind.value = null
      statusLabel.value = ''
    } else {
      stopPolling()
    }
  },
)

const isBusy = (): boolean => submitting.value || polling.value

const pollUntilReady = (resourceId: string, generation: number, name: string): void => {
  polling.value = true
  statusLabel.value = 'Creating database…'
  let attempts = 0
  const maxAttempts = 30

  pollTimer = setInterval(async () => {
    attempts += 1
    try {
      const res = await fetch(`/databases/${resourceId}/status`, {
        headers: { Accept: 'application/json' },
      })
      if (!res.ok) return
      const data = (await res.json()) as {
        status: string
        generation: number
        logical_name: string
      }

      if (data.status === 'ready') {
        stopPolling()
        statusLabel.value = 'Preparing credentials…'
        const rotRes = await fetch(`/databases/${resourceId}/rotate`, {
          method: 'POST',
          headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
          body: JSON.stringify({ generation: data.generation || generation }),
        })
        if (rotRes.ok) {
          const credential = (await rotRes.json()) as ReadyCredentialPayload
          logicalName.value = ''
          emit('ready', credential)
          emit('update:open', false)
          emit('created', { status: 'ready', logicalName: name, id: resourceId })
          return
        }
        toast.warning(`${name} is ready.`, {
          description: 'Open the Connect tab to generate your password.',
        })
        logicalName.value = ''
        emit('created', { status: 'ready', logicalName: name, id: resourceId })
        emit('update:open', false)
        return
      }

      if (data.status === 'outcome_unknown' || data.status === 'failed') {
        stopPolling()
        errorMessage.value = `Provisioning stopped with status "${data.status}". Check Activity for details.`
        errorKind.value = 'unknown'
        emit('created', { status: data.status, logicalName: name, id: resourceId })
        return
      }
    } catch {
      // Transient polling hiccup; keep trying until timeout
    }

    if (attempts >= maxAttempts) {
      stopPolling()
      toast.info(`${name} is still provisioning. Check the Databases page shortly.`)
      logicalName.value = ''
      emit('created', { status: 'provisioning', logicalName: name, id: resourceId })
      emit('update:open', false)
    }
  }, 1000)
}

const submit = async (): Promise<void> => {
  const trimmed = logicalName.value.trim()
  if (!trimmed || isBusy()) return

  submitting.value = true
  errorMessage.value = null
  errorKind.value = null

  const key = `ui-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`

  try {
    const res = await fetch('/databases', {
      method: 'POST',
      headers: csrfHeaders({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'Idempotency-Key': key,
      }),
      body: JSON.stringify({ logicalName: trimmed }),
    })

    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to create database.')
      errorMessage.value = err.message
      errorKind.value = err.kind
      return
    }

    const data = (await res.json()) as {
      database_resource_id?: string
      generation?: number
      status?: string
    }

    if (data.database_resource_id) {
      pollUntilReady(data.database_resource_id, data.generation ?? 1, trimmed)
      return
    }

    logicalName.value = ''
    toast.success(`Database ${trimmed} requested.`)
    emit('created', { status: data.status, logicalName: trimmed })
    emit('update:open', false)
  } catch {
    errorMessage.value = 'Network error. Please try again.'
    errorKind.value = 'unknown'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <DialogRoot :open="open" @update:open="(v) => { if (!isBusy()) emit('update:open', v) }">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]" />
      <DialogContent
        class="fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-[440px] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-card p-5 shadow-modal"
        @pointer-down-outside="(e) => { if (isBusy()) e.preventDefault() }"
        @escape-key-down="(e) => { if (isBusy()) e.preventDefault() }"
      >
        <div class="flex flex-col gap-1">
          <DialogTitle class="text-base text-foreground">Create database</DialogTitle>
          <DialogDescription class="text-sm text-muted-foreground">
            Give your PostgreSQL 16 database a short name. We'll notify you as soon as it's ready.
          </DialogDescription>
        </div>

        <form class="mt-5 flex flex-col gap-4" @submit.prevent="submit">
          <Alert
            v-if="errorMessage && errorKind !== 'validation'"
            :variant="errorKind === 'rate_limit' ? 'default' : 'destructive'"
            :class="errorKind === 'rate_limit' ? 'bg-warning-bg text-warning-fg' : ''"
          >
            <AlertDescription>{{ errorMessage }}</AlertDescription>
          </Alert>

          <div v-if="polling" class="flex items-center gap-3 rounded-md bg-muted px-3 py-3 text-sm text-foreground">
            <Spinner />
            <span>{{ statusLabel || 'Creating database…' }}</span>
          </div>

          <div v-else class="flex flex-col gap-1.5">
            <Label for="create-db-logical-name">Database name</Label>
            <Input
              id="create-db-logical-name"
              v-model="logicalName"
              type="text"
              required
              autofocus
              autocomplete="off"
              :aria-invalid="errorKind === 'validation'"
              class="font-mono"
              placeholder="app-staging"
            />
            <p v-if="errorKind === 'validation' && errorMessage" class="text-xs text-destructive">{{ errorMessage }}</p>
            <p v-else class="text-xs text-muted-foreground">Lowercase letters, numbers, underscores, or hyphens.</p>
          </div>

          <div class="mt-2 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button
              type="button"
              variant="outline"
              :disabled="isBusy()"
              @click="emit('update:open', false)"
            >
              Cancel
            </Button>
            <Button v-if="!polling" type="submit" :disabled="submitting || !logicalName.trim()">
              <Spinner v-if="submitting" data-icon="inline-start" />
              <span>{{ submitting ? 'Submitting…' : 'Create database' }}</span>
            </Button>
          </div>
        </form>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
