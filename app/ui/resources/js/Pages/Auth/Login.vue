<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { csrfHeaders } from '@/lib/csrf'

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
})

const submit = (): void => {
  form.post('/login', { headers: csrfHeaders() })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-[#F5F5F5] p-6">
    <section class="vega-surface w-full max-w-md p-8">
      <header class="mb-6">
        <h1 class="text-2xl text-[#111111]">Sign in to utomo.app</h1>
        <p class="mt-1 text-sm text-[#525252]">
          Managed PostgreSQL 16 with explicit isolation and truthful status.
        </p>
      </header>

      <form class="space-y-4" @submit.prevent="submit">
        <div>
          <label for="email" class="block text-sm text-[#111111]">Email address</label>
          <input
            id="email"
            v-model="form.email"
            type="email"
            autocomplete="email"
            required
            class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-[#FFFFFF] px-3 py-2 text-sm text-[#111111]"
            placeholder="dev@utomo.app"
          />
        </div>

        <div>
          <label for="password" class="block text-sm text-[#111111]">Password</label>
          <input
            id="password"
            v-model="form.password"
            type="password"
            autocomplete="current-password"
            required
            class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-[#FFFFFF] px-3 py-2 text-sm text-[#111111]"
            placeholder="At least 12 characters"
          />
        </div>

        <button type="submit" :disabled="form.processing" class="vega-btn-primary w-full text-sm">
          Continue with Email
        </button>
      </form>

      <div class="my-6 flex items-center gap-3 text-xs text-[#525252]">
        <span class="h-px flex-1 bg-[#E5E5E5]" />
        <span>or</span>
        <span class="h-px flex-1 bg-[#E5E5E5]" />
      </div>

      <div class="space-y-2.5">
        <button
          type="button"
          disabled
          aria-disabled="true"
          class="vega-btn-secondary flex w-full items-center justify-between text-sm"
        >
          <span>Continue with GitHub</span>
          <span class="rounded-full border border-[#E4E4E7] bg-[#F4F4F5] px-2 py-0.5 text-xs text-[#3F3F46]">
            Coming Soon
          </span>
        </button>

        <button
          type="button"
          disabled
          aria-disabled="true"
          class="vega-btn-secondary flex w-full items-center justify-between text-sm"
        >
          <span>Continue with Google</span>
          <span class="rounded-full border border-[#E4E4E7] bg-[#F4F4F5] px-2 py-0.5 text-xs text-[#3F3F46]">
            Coming Soon
          </span>
        </button>
      </div>
    </section>
  </main>
</template>
