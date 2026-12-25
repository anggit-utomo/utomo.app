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
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  invited: [payload: { acceptPath?: string }]
}>()

const email = ref('')
const role = ref<'member' | 'admin'>('member')
const submitting = ref(false)
const errorMessage = ref<string | null>(null)

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      errorMessage.value = null
    }
  },
)

const submit = async (): Promise<void> => {
  const trimmed = email.value.trim()
  if (!trimmed || submitting.value) return

  submitting.value = true
  errorMessage.value = null

  try {
    const res = await fetch('/members/invitations', {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ email: trimmed, role: role.value }),
    })

    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to send invitation.')
      errorMessage.value = err.message
      return
    }

    const data = (await res.json()) as { acceptPath?: string }
    email.value = ''
    role.value = 'member'
    toast.success(`Invitation created for ${trimmed}.`)
    emit('invited', data)
    emit('update:open', false)
  } catch {
    errorMessage.value = 'Network error. Please try again.'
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
        class="fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-[440px] -translate-x-1/2 -translate-y-1/2 rounded-lg border border-border bg-card p-5 shadow-modal"
      >
        <div class="flex flex-col gap-1">
          <DialogTitle class="text-base text-foreground">Invite member</DialogTitle>
          <DialogDescription class="text-sm text-muted-foreground">
            Accepting an invitation never transfers workspace ownership or Payer responsibility.
          </DialogDescription>
        </div>

        <form class="mt-5 flex flex-col gap-4" @submit.prevent="submit">
          <Alert v-if="errorMessage" variant="destructive">
            <AlertDescription>{{ errorMessage }}</AlertDescription>
          </Alert>

          <div class="flex flex-col gap-1.5">
            <Label for="invite-email">Email address</Label>
            <Input
              id="invite-email"
              v-model="email"
              type="email"
              required
              placeholder="teammate@example.com"
            />
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="invite-role">Role</Label>
            <Select v-model="role">
              <SelectTrigger id="invite-role">
                <SelectValue placeholder="Select role" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="member">Member</SelectItem>
                  <SelectItem value="admin">Admin</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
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
            <Button type="submit" :disabled="submitting || !email.trim()">
              <Spinner v-if="submitting" data-icon="inline-start" />
              <span>{{ submitting ? 'Sending invite…' : 'Send invitation' }}</span>
            </Button>
          </div>
        </form>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
