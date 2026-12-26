<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { CheckCircle2, AlertTriangle } from 'lucide-vue-next'
import { ref } from 'vue'
import { csrfHeaders } from '@/lib/csrf'
import { parseApiError } from '@/lib/http'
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
const resendSent = ref(false)
const alreadyVerified = ref(false)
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
    const data = res.ok ? ((await res.json().catch(() => ({}))) as { status?: string; message?: string }) : null
    if (res.ok) {
      resendMessage.value = data?.message ?? 'Verification email sent. Check your inbox.'
      if (data?.status === 'already_verified') {
        alreadyVerified.value = true
      } else {
        resendSent.value = true
      }
    } else {
      const err = await parseApiError(res, 'Unable to resend verification email.')
      resendError.value = err.message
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
    <Card class="w-full max-w-[440px] gap-4">
      <CardHeader class="flex flex-col gap-1.5">
        <div class="flex items-center gap-2">
          <CardTitle class="text-xl tracking-[-0.01em]">
            {{ props.verified ? 'Email verified' : 'Verification link invalid' }}
          </CardTitle>
          <CheckCircle2 v-if="props.verified" class="size-5 shrink-0 text-green-700 dark:text-green-300" />
          <AlertTriangle v-else class="size-5 shrink-0 text-destructive" />
        </div>
        <CardDescription class="text-pretty">
          {{
            props.verified
              ? 'Your email is confirmed. You can return to your dashboard and create your first database.'
              : props.authenticated
                ? 'This verification link may have expired or already been used.'
                : 'This verification link may have expired or already been used. Sign in to request a new one.'
          }}
        </CardDescription>
      </CardHeader>

      <CardContent v-if="(!props.verified && props.error) || resendMessage || resendError" class="flex flex-col gap-3">
        <Alert v-if="!props.verified && props.error" variant="destructive">
          <AlertDescription>{{ props.error }}</AlertDescription>
        </Alert>

        <Alert v-if="resendMessage" variant="success">
          <AlertDescription>{{ resendMessage }}</AlertDescription>
        </Alert>

        <Alert v-if="resendError" variant="destructive">
          <AlertDescription>{{ resendError }}</AlertDescription>
        </Alert>
      </CardContent>

      <CardFooter class="flex flex-col gap-2 pt-1 sm:flex-row sm:justify-end">
        <Button
          v-if="!props.verified && props.authenticated && !alreadyVerified"
          variant="outline"
          :disabled="resending || resendSent"
          class="w-full sm:w-auto"
          @click="resend"
        >
          <Spinner v-if="resending" data-icon="inline-start" />
          <span>{{ resending ? 'Sending…' : resendSent ? 'Email sent' : 'Resend verification email' }}</span>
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
