<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Button } from '@/components/ui/button'

interface CredentialPayload {
  revealOnce: true
  databaseResourceId: string
  version: number
  oneTimePassword: string
  notice: string
}

const props = defineProps<{
  credential: CredentialPayload | null
}>()

const emit = defineEmits<{
  (e: 'dismiss'): void
}>()

// Hold password in a local ref strictly while open; scrub immediately on dismiss.
const visiblePassword = ref<string | null>(props.credential?.oneTimePassword ?? null)
const dismissed = ref(false)
const copied = ref(false)

watch(
  () => props.credential,
  (next) => {
    if (next && !dismissed.value) {
      visiblePassword.value = next.oneTimePassword
    } else {
      visiblePassword.value = null
    }
  },
)

const dismiss = (): void => {
  visiblePassword.value = null
  dismissed.value = true
  copied.value = false
  emit('dismiss')
}

const copyPassword = async (): Promise<void> => {
  if (!visiblePassword.value) return
  await navigator.clipboard.writeText(visiblePassword.value)
  copied.value = true
}

const onKeydown = (event: KeyboardEvent): void => {
  if (event.key === 'Escape' && visiblePassword.value !== null) {
    dismiss()
  }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => {
  visiblePassword.value = null
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <div
    v-if="visiblePassword !== null && props.credential !== null"
    role="dialog"
    aria-modal="true"
    aria-labelledby="one-time-credential-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/30 p-4 backdrop-blur-[2px] dark:bg-black/90"
  >
    <div class="w-full max-w-md rounded-lg bg-card p-5 text-card-foreground shadow-modal">
      <h2 id="one-time-credential-title" class="text-base text-foreground">
        One-time database password (v{{ props.credential.version }})
      </h2>
      <p class="mt-2 text-sm text-muted-foreground text-pretty">
        {{ props.credential.notice }}
      </p>

      <div class="mt-4 flex items-center gap-2 rounded-md bg-muted p-3">
        <code class="flex-1 break-all font-mono text-xs text-foreground" data-testid="one-time-password">
          {{ visiblePassword }}
        </code>
        <Button type="button" variant="outline" size="sm" @click="copyPassword">
          {{ copied ? 'Copied' : 'Copy' }}
        </Button>
      </div>

      <div class="mt-6 flex justify-end">
        <Button type="button" @click="dismiss">
          I have saved this password
        </Button>
      </div>
    </div>
  </div>
</template>
