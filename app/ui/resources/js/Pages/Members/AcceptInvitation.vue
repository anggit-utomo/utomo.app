<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3'
import { AlertTriangle, CheckCircle2, UserPlus } from 'lucide-vue-next'
import { csrfHeaders } from '@/lib/csrf'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/spinner'

const props = defineProps<{
  token: string
  authenticated: boolean
  accepted: boolean
  error: string | null
  role: string | null
}>()

const form = useForm({
  token: props.token,
})

const accept = (): void => {
  form.post('/invitations/accept', { headers: csrfHeaders() })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-5 sm:p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-2">
        <div class="flex items-center gap-2">
          <CheckCircle2 v-if="props.accepted" class="size-5 text-emerald-700" />
          <AlertTriangle v-else-if="props.error" class="size-5 text-destructive" />
          <UserPlus v-else class="size-5 text-foreground" />
          <CardTitle class="text-xl tracking-[-0.01em]">
            {{
              props.accepted
                ? 'Invitation accepted'
                : props.error
                  ? 'Invitation unavailable'
                  : 'Accept organization invitation'
            }}
          </CardTitle>
        </div>
        <CardDescription class="text-pretty">
          {{
            props.accepted
              ? `You joined the workspace as ${props.role ?? 'member'}. Accepting an invitation never transfers ownership or Payer responsibility.`
              : props.error
                ? 'This invitation link may be invalid, revoked, already used, or expired.'
                : 'Confirm below to join this workspace. Ownership and Payer responsibility remain with the workspace owner.'
          }}
        </CardDescription>
      </CardHeader>

      <CardContent v-if="props.error">
        <Alert variant="destructive">
          <AlertDescription>{{ props.error }}</AlertDescription>
        </Alert>
      </CardContent>

      <CardFooter class="flex flex-col gap-2 sm:flex-row sm:justify-end">
        <Button v-if="props.accepted" as-child class="w-full sm:w-auto">
          <Link href="/">Go to Dashboard</Link>
        </Button>

        <template v-else-if="!props.authenticated">
          <Button as-child variant="outline" class="w-full sm:w-auto">
            <Link href="/login">Sign in to accept</Link>
          </Button>
          <Button as-child class="w-full sm:w-auto">
            <Link href="/register">Create account</Link>
          </Button>
        </template>

        <template v-else-if="props.token && !props.error">
          <Button as-child variant="outline" class="w-full sm:w-auto">
            <Link href="/">Cancel</Link>
          </Button>
          <Button :disabled="form.processing" class="w-full sm:w-auto" @click="accept">
            <Spinner v-if="form.processing" data-icon="inline-start" />
            <span>{{ form.processing ? 'Accepting…' : 'Accept invitation' }}</span>
          </Button>
        </template>

        <Button v-else as-child variant="outline" class="w-full sm:w-auto">
          <Link href="/">Back to Dashboard</Link>
        </Button>
      </CardFooter>
    </Card>
  </main>
</template>
