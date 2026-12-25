<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { CheckCircle2, AlertTriangle } from 'lucide-vue-next'
import { ref } from 'vue'
import { csrfHeaders } from '@/lib/csrf'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'

const props = withDefaults(
  defineProps<{
    verified: boolean
    error?: string | null
    authenticated?: boolean
  }>(),
  {
    error: null,
    authenticated: false,
  },
)

const resending = ref(false)
const resendMessage = ref<string | null>(null)
const resendError = ref<string | null>(null)

const resend = async (): Promise<void> => {
  resending.value = true
  resendMessage.value = null
  resendError.value = null
  try {
    const res = await fetch('/email/verification/resend', {
      method: 'POST',
      headers: csrfHeaders({ Accept: 'application/json' }),
    })
    const data = (await res.json().catch(() => ({}))) as { message?: string; error?: string }
    if (res.ok) {
      resendMessage.value = data.message ?? 'Verification email sent. Check your inbox.'
    } else if (res.status === 429) {
      resendError.value = 'Too many requests. Please wait a moment and try again.'
    } else {
      resendError.value = data.error ?? 'Unable to resend verification email.'
    }
  } catch {
    resendError.value = 'Network error. Please try again.'
  } finally {
    resending.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-5 sm:p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-2">
        <div class="flex items-center gap-2">
          <CheckCircle2 v-if="props.verified" class="size-5 text-emerald-700" />
          <AlertTriangle v-else class="size-5 text-destructive" />
          <CardTitle class="text-xl tracking-[-0.01em]">
            {{ props.verified ? 'Email verified' : 'Verification link invalid' }}
          </CardTitle>
        </div>
        <CardDescription class="text-pretty">
          {{
            props.verified
              ? 'Your email address is confirmed. You can now claim a Founding 20 slot from your dashboard.'
              : 'This verification link may have expired or already been used.'
          }}
        </CardDescription>
      </CardHeader>

      <CardContent class="flex flex-col gap-4">
        <Alert v-if="!props.verified && props.error" variant="destructive">
          <AlertDescription>{{ props.error }}</AlertDescription>
        </Alert>

        <Alert v-if="resendMessage">
          <AlertDescription>{{ resendMessage }}</AlertDescription>
        </Alert>

        <Alert v-if="resendError" variant="destructive">
          <AlertDescription>{{ resendError }}</AlertDescription>
        </Alert>
      </CardContent>

      <CardFooter class="flex flex-col gap-2 sm:flex-row sm:justify-end">
        <Button
          v-if="!props.verified && props.authenticated"
          variant="outline"
          :disabled="resending"
          class="w-full sm:w-auto"
          @click="resend"
        >
          <Spinner v-if="resending" data-icon="inline-start" />
          <span>{{ resending ? 'Sending…' : 'Resend verification email' }}</span>
        </Button>

        <Button as-child class="w-full sm:w-auto">
          <Link :href="props.authenticated ? '/' : '/login'">
            {{ props.authenticated ? 'Go to Dashboard' : 'Go to Sign In' }}
          </Link>
        </Button>
      </CardFooter>
    </Card>
  </main>
</template>
