<script setup lang="ts">
import { ref, watch } from 'vue'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  created: [payload: { status?: string; logicalName: string }]
}>()

const logicalName = ref('')
const submitting = ref(false)
const errorMessage = ref<string | null>(null)
const errorKind = ref<string | null>(null)

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      errorMessage.value = null
      errorKind.value = null
    }
  },
)

const submit = async (): Promise<void> => {
  const trimmed = logicalName.value.trim()
  if (!trimmed || submitting.value) return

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
      const err = await parseApiError(res, 'Unable to provision database.')
      errorMessage.value = err.message
      errorKind.value = err.kind
      return
    }

    const data = (await res.json()) as { status?: string }
    logicalName.value = ''
    toast.success(`Provisioning requested for ${trimmed}.`, {
      description: `Request accepted (${data.status ?? 'accepted'}).`,
    })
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
  <DialogRoot :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]" />
      <DialogContent
        class="fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-[440px] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-card p-5 shadow-modal"
      >
        <div class="flex flex-col gap-1">
          <DialogTitle class="text-base text-foreground">Create PostgreSQL database</DialogTitle>
          <DialogDescription class="text-sm text-muted-foreground">
            Requests are accepted asynchronously (202 Accepted) with Idempotency-Key protection.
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

          <div class="flex flex-col gap-1.5">
            <Label for="create-db-logical-name">Logical name</Label>
            <Input
              id="create-db-logical-name"
              v-model="logicalName"
              type="text"
              required
              autofocus
              autocomplete="off"
              :aria-invalid="errorKind === 'validation'"
              class="font-mono"
              placeholder="app-production"
            />
            <p v-if="errorKind === 'validation' && errorMessage" class="text-xs text-destructive">{{ errorMessage }}</p>
            <p v-else class="text-xs text-muted-foreground">Use lowercase letters, numbers, underscores, or hyphens.</p>
          </div>

          <div class="mt-2 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button
              type="button"
              variant="outline"
              :disabled="submitting"
              @click="emit('update:open', false)"
            >
              Cancel
            </Button>
            <Button type="submit" :disabled="submitting || !logicalName.trim()">
              <Spinner v-if="submitting" data-icon="inline-start" />
              <span>{{ submitting ? 'Provisioning…' : 'Create database' }}</span>
            </Button>
          </div>
        </form>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
