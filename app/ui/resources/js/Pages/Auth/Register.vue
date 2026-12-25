<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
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
    old?: { email?: string; tenantName?: string }
  }>(),
  {
    errors: () => ({}),
    old: () => ({}),
  },
)

const statusAlert = ref<string | null>(null)
const needsRefresh = ref(false)
const form = useForm({
  tenantName: props.old?.tenantName ?? '',
  email: props.old?.email ?? '',
  password: '',
})

const tenantError = computed(() => form.errors.tenantName || props.errors?.tenantName || null)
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
  form.post('/register', {
    headers: csrfHeaders(),
    onError: () => {
      form.reset('password')
    },
  })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-5 sm:p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-1">
        <CardTitle class="text-2xl tracking-[-0.01em] text-balance">Create your utomo.app account</CardTitle>
        <CardDescription class="text-pretty">
          Start with a personal workspace and verify your email to claim Founding 20.
        </CardDescription>
      </CardHeader>

      <CardContent class="flex flex-col gap-6">
        <Alert
          v-if="statusAlert"
          variant="destructive"
          class="flex flex-wrap items-center justify-between gap-2"
        >
          <AlertDescription class="flex-1">{{ statusAlert }}</AlertDescription>
          <Button v-if="needsRefresh" type="button" variant="outline" size="sm" class="shrink-0" @click="refreshPage">
            Refresh page
          </Button>
        </Alert>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
          <div class="flex flex-col gap-1.5">
            <Label for="tenant-name">Workspace name</Label>
            <Input
              id="tenant-name"
              v-model="form.tenantName"
              type="text"
              required
              :aria-invalid="Boolean(tenantError)"
              placeholder="Personal"
            />
            <p v-if="tenantError" class="text-xs text-destructive">{{ tenantError }}</p>
          </div>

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
            <p v-if="emailError" class="text-xs text-destructive">{{ emailError }}</p>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="password">Password</Label>
            <Input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="new-password"
              required
              minlength="12"
              :aria-invalid="Boolean(passwordError)"
              placeholder="At least 12 characters"
            />
            <p v-if="passwordError" class="text-xs text-destructive">{{ passwordError }}</p>
            <p v-else class="text-xs text-muted-foreground">Must be at least 12 characters.</p>
          </div>

          <Button type="submit" :disabled="form.processing" class="w-full">
            <Spinner v-if="form.processing" data-icon="inline-start" />
            <span>{{ form.processing ? 'Creating account…' : 'Create account' }}</span>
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
        <span>Already have an account?</span>
        <Link href="/login" class="ml-1 text-foreground underline underline-offset-4">
          Sign in
        </Link>
      </CardFooter>
    </Card>
  </main>
</template>
