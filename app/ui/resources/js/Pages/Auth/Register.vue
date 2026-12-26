<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { Eye, EyeOff } from '@lucide/vue'
import { csrfHeaders } from '@/lib/csrf'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Separator } from '@/components/ui/separator'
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
const confirmError = ref<string | null>(null)
const showPassword = ref(false)
const showPasswordConfirmation = ref(false)
const form = useForm({
  tenantName: props.old?.tenantName ?? '',
  email: props.old?.email ?? '',
  password: '',
  passwordConfirmation: '',
})

const tenantError = computed(() => form.errors.tenantName || props.errors?.tenantName || null)
const emailError = computed(() => form.errors.email || props.errors?.email || null)
const passwordError = computed(() => form.errors.password || props.errors?.password || null)
const passwordConfirmationError = computed(
  () => confirmError.value || form.errors.passwordConfirmation || props.errors?.passwordConfirmation || null,
)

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
  confirmError.value = null

  if (form.password !== form.passwordConfirmation) {
    confirmError.value = 'Passwords do not match.'
    return
  }

  form.post('/register', {
    headers: csrfHeaders(),
    onError: () => {
      form.reset('password', 'passwordConfirmation')
    },
  })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-5 sm:p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-1">
        <CardTitle class="text-2xl tracking-[-0.01em] text-balance">Create your account</CardTitle>
        <CardDescription class="text-pretty">
          Managed PostgreSQL, ready in seconds.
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

        <form class="flex flex-col gap-5" @submit.prevent="submit">
          <FieldGroup class="gap-4">
            <Field :data-invalid="Boolean(tenantError) || undefined">
              <FieldLabel for="tenant-name">Workspace name</FieldLabel>
              <Input
                id="tenant-name"
                v-model="form.tenantName"
                type="text"
                autofocus
                required
                :aria-invalid="Boolean(tenantError)"
                placeholder="Personal"
              />
              <FieldError v-if="tenantError">{{ tenantError }}</FieldError>
            </Field>

            <Field :data-invalid="Boolean(emailError) || undefined">
              <FieldLabel for="email">Email address</FieldLabel>
              <Input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="email"
                required
                :aria-invalid="Boolean(emailError)"
                placeholder="dev@utomo.app"
              />
              <FieldError v-if="emailError">{{ emailError }}</FieldError>
            </Field>

            <Field :data-invalid="Boolean(passwordError) || undefined">
              <FieldLabel for="password">Password</FieldLabel>
              <div class="relative">
                <Input
                  id="password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  required
                  minlength="12"
                  :aria-invalid="Boolean(passwordError)"
                  placeholder="At least 12 characters"
                  class="pr-9"
                />
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-sm"
                  class="absolute top-1/2 right-1 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                  :aria-label="showPassword ? 'Hide password' : 'Show password'"
                  @click="showPassword = !showPassword"
                >
                  <EyeOff v-if="showPassword" />
                  <Eye v-else />
                </Button>
              </div>
              <FieldError v-if="passwordError">{{ passwordError }}</FieldError>
              <FieldDescription v-else class="text-xs">Must be at least 12 characters.</FieldDescription>
            </Field>

            <Field :data-invalid="Boolean(passwordConfirmationError) || undefined">
              <FieldLabel for="password-confirmation">Confirm password</FieldLabel>
              <div class="relative">
                <Input
                  id="password-confirmation"
                  v-model="form.passwordConfirmation"
                  :type="showPasswordConfirmation ? 'text' : 'password'"
                  autocomplete="new-password"
                  required
                  minlength="12"
                  :aria-invalid="Boolean(passwordConfirmationError)"
                  placeholder="Re-enter your password"
                  class="pr-9"
                />
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-sm"
                  class="absolute top-1/2 right-1 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                  :aria-label="showPasswordConfirmation ? 'Hide confirm password' : 'Show confirm password'"
                  @click="showPasswordConfirmation = !showPasswordConfirmation"
                >
                  <EyeOff v-if="showPasswordConfirmation" />
                  <Eye v-else />
                </Button>
              </div>
              <FieldError v-if="passwordConfirmationError">{{ passwordConfirmationError }}</FieldError>
            </Field>
          </FieldGroup>

          <Button type="submit" :disabled="form.processing" class="w-full">
            <Spinner v-if="form.processing" data-icon="inline-start" />
            <span>{{ form.processing ? 'Creating account…' : 'Create account' }}</span>
          </Button>
        </form>

        <div class="flex items-center gap-3 text-xs text-muted-foreground">
          <Separator class="flex-1" />
          <span>or</span>
          <Separator class="flex-1" />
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

      <CardFooter class="justify-center border-t pt-4 text-xs text-muted-foreground">
        <span>Already have an account?</span>
        <Link href="/login" class="ml-1 text-foreground link-underline">
          Sign in
        </Link>
      </CardFooter>
    </Card>
  </main>
</template>
