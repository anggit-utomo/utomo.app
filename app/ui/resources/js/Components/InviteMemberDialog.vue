<script setup lang="ts">
import { ref, watch } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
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
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="max-w-[440px]">
      <DialogHeader>
        <DialogTitle>Invite member</DialogTitle>
        <DialogDescription>
          Invite a teammate by email and choose their role.
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-5" @submit.prevent="submit">
        <Alert v-if="errorMessage" variant="destructive">
          <AlertDescription>{{ errorMessage }}</AlertDescription>
        </Alert>

        <FieldGroup class="gap-4">
          <Field>
            <FieldLabel for="invite-email">Email address</FieldLabel>
            <Input
              id="invite-email"
              v-model="email"
              type="email"
              autofocus
              required
              placeholder="teammate@example.com"
            />
          </Field>

          <Field>
            <FieldLabel for="invite-role">Role</FieldLabel>
            <Select v-model="role">
              <SelectTrigger id="invite-role" class="w-full">
                <SelectValue placeholder="Select role" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="member">Member</SelectItem>
                  <SelectItem value="admin">Admin</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
        </FieldGroup>

        <DialogFooter>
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
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
