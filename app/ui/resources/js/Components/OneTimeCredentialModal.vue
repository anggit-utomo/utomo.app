<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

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
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
  >
    <div class="vega-surface w-full max-w-md p-6">
      <h2 id="one-time-credential-title" class="text-lg text-[#111111]">
        One-time database password (v{{ props.credential.version }})
      </h2>
      <p class="mt-2 text-sm text-[#525252]">
        {{ props.credential.notice }}
      </p>

      <div class="mt-4 flex items-center gap-2 rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] p-3">
        <code class="flex-1 break-all text-sm text-[#111111]" data-testid="one-time-password">
          {{ visiblePassword }}
        </code>
        <button type="button" class="vega-btn-secondary text-xs" @click="copyPassword">
          {{ copied ? 'Copied' : 'Copy' }}
        </button>
      </div>

      <div class="mt-6 flex justify-end">
        <button type="button" class="vega-btn-primary text-sm" @click="dismiss">
          I have saved this password
        </button>
      </div>
    </div>
  </div>
</template>
