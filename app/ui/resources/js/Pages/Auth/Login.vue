<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { csrfHeaders } from '@/lib/csrf'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'

interface AuthProvider {
  id: string
  label: string
  enabled: boolean
  badge: string | null
}

const props = withDefaults(
  defineProps<{
    providers: AuthProvider[]
    errors?: Record<string, string>
    old?: { email?: string }
  }>(),
  {
    errors: () => ({}),
    old: () => ({}),
  },
)

const statusAlert = ref<string | null>(null)
const needsRefresh = ref(false)
const form = useForm({
  email: props.old?.email ?? '',
  password: '',
})

const emailError = computed(() => form.errors.email || props.errors?.email || null)
const passwordError = computed(() => form.errors.password || props.errors?.password || null)

const refreshPage = (): void => {
  window.location.reload()
}

const offInvalid = router.on('invalid', (event) => {
  const status = event.detail.response.status
  if (status === 419) {
    event.preventDefault()
    statusAlert.value = 'Your session token expired. Refresh the page and try again.'
    needsRefresh.value = true
  } else if (status === 429) {
    event.preventDefault()
    statusAlert.value = 'Too many requests. Please wait a moment and try again.'
    needsRefresh.value = false
  }
})
onBeforeUnmount(() => offInvalid())

const submit = (): void => {
  statusAlert.value = null
  needsRefresh.value = false
  form.post('/login', {
    headers: csrfHeaders(),
    onError: () => {
      form.reset('password')
    },
    onCancel: () => {
      statusAlert.value = 'Request cancelled.'
    },
  })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-5 sm:p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-1">
        <CardTitle class="text-2xl tracking-[-0.01em] text-balance">Sign in to utomo.app</CardTitle>
        <CardDescription class="text-pretty">
          Managed PostgreSQL 16 with explicit isolation and truthful status.
        </CardDescription>
      </CardHeader>

      <CardContent class="flex flex-col gap-6">
        <Alert
          v-if="statusAlert || emailError"
          variant="destructive"
          class="flex flex-wrap items-center justify-between gap-2"
        >
          <AlertDescription class="flex-1">{{ statusAlert ?? emailError }}</AlertDescription>
          <Button v-if="needsRefresh" type="button" variant="outline" size="sm" class="shrink-0" @click="refreshPage">
            Refresh page
          </Button>
        </Alert>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
          <div class="flex flex-col gap-1.5">
            <Label for="email">Email address</Label>
            <Input
              id="email"
              v-model="form.email"
              type="email"
              autocomplete="email"
              required
              :aria-invalid="Boolean(emailError)"
              placeholder="dev@utomo.app"
            />
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="password">Password</Label>
            <Input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              required
              :aria-invalid="Boolean(passwordError)"
              placeholder="At least 12 characters"
            />
            <p v-if="passwordError" class="text-xs text-destructive">{{ passwordError }}</p>
          </div>

          <Button type="submit" :disabled="form.processing" class="w-full">
            <Spinner v-if="form.processing" data-icon="inline-start" />
            <span>{{ form.processing ? 'Signing in…' : 'Continue with Email' }}</span>
          </Button>
        </form>

        <div class="flex items-center gap-3 text-xs text-muted-foreground">
          <span class="h-px flex-1 bg-border" />
          <span>or</span>
          <span class="h-px flex-1 bg-border" />
        </div>

        <div class="flex flex-col gap-2.5">
          <Button
            type="button"
            variant="outline"
            disabled
            aria-disabled="true"
            class="w-full justify-between"
          >
            <span>Continue with GitHub</span>
            <Badge variant="secondary">Coming Soon</Badge>
          </Button>

          <Button
            type="button"
            variant="outline"
            disabled
            aria-disabled="true"
            class="w-full justify-between"
          >
            <span>Continue with Google</span>
            <Badge variant="secondary">Coming Soon</Badge>
          </Button>
        </div>
      </CardContent>

      <CardFooter class="justify-center border-t border-border pt-4 text-xs text-muted-foreground">
        <span>Don't have an account?</span>
        <Link href="/register" class="ml-1 text-foreground underline underline-offset-4">
          Create account
        </Link>
      </CardFooter>
    </Card>
  </main>
</template>
