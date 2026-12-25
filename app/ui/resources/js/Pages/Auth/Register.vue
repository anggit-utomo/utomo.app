<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { csrfHeaders } from '@/lib/csrf'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

interface AuthProvider {
  id: string
  label: string
  enabled: boolean
  badge: string | null
}

defineProps<{
  providers: AuthProvider[]
}>()

const form = useForm({
  email: '',
  password: '',
  tenantName: '',
})

const submit = (): void => {
  form.post('/register', { headers: csrfHeaders() })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-background p-6">
    <Card class="w-full max-w-[440px]">
      <CardHeader class="flex flex-col gap-1">
        <CardTitle class="text-2xl tracking-[-0.01em] text-balance">Create your utomo.app account</CardTitle>
        <CardDescription class="text-pretty">
          Start with a personal workspace and verify your email to claim Founding 20.
        </CardDescription>
      </CardHeader>

      <CardContent class="flex flex-col gap-6">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
          <div class="flex flex-col gap-1.5">
            <Label for="tenant-name">Workspace name</Label>
            <Input
              id="tenant-name"
              v-model="form.tenantName"
              type="text"
              required
              placeholder="Personal"
            />
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="email">Email address</Label>
            <Input
              id="email"
              v-model="form.email"
              type="email"
              autocomplete="email"
              required
              placeholder="dev@utomo.app"
            />
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="password">Password</Label>
            <Input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="new-password"
              required
              placeholder="At least 12 characters"
            />
          </div>

          <Button type="submit" :disabled="form.processing" class="w-full">
            Continue with Email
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
    </Card>
  </main>
</template>
