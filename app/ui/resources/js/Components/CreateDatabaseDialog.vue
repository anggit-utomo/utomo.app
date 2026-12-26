<script setup lang="ts">
import { ref, watch } from 'vue'
import { queueDatabaseCreation, type ReadyCredentialPayload } from '@/lib/provisioningStore'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

export type { ReadyCredentialPayload }

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  created: [payload: { logicalName: string }]
}>()

const logicalName = ref('')
const validationError = ref<string | null>(null)

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      validationError.value = null
    }
  },
)

const submit = (): void => {
  const trimmed = logicalName.value.trim()
  if (!trimmed) return

  if (!/^[a-z][a-z0-9-]{2,47}$/.test(trimmed)) {
    validationError.value = 'Use 3–48 lowercase letters, numbers, or hyphens starting with a letter.'
    return
  }

  logicalName.value = ''
  validationError.value = null
  emit('update:open', false)
  queueDatabaseCreation(trimmed)
  emit('created', { logicalName: trimmed })
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="max-w-[440px]">
      <DialogHeader>
        <DialogTitle>Create database</DialogTitle>
        <DialogDescription>
          Give your PostgreSQL 16 database a short name.
        </DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-5" @submit.prevent="submit">
        <Field :data-invalid="Boolean(validationError) || undefined">
          <FieldLabel for="create-db-logical-name">Database name</FieldLabel>
          <Input
            id="create-db-logical-name"
            v-model="logicalName"
            type="text"
            required
            autofocus
            autocomplete="off"
            :aria-invalid="Boolean(validationError)"
            class="font-mono"
            placeholder="app-staging"
          />
          <FieldError v-if="validationError">{{ validationError }}</FieldError>
          <FieldDescription v-else>Lowercase letters, numbers, or hyphens (3–48 chars).</FieldDescription>
        </Field>

        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            Cancel
          </Button>
          <Button type="submit" :disabled="!logicalName.trim()">
            Create database
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
