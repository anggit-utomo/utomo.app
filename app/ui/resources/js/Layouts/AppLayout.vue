<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import StatusBadge from '../Components/StatusBadge.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning'
  description: string
}

interface StudioContext {
  logicalName: string
  generation: number
  badge: BadgeMeta
}

withDefaults(
  defineProps<{
    planLabel?: string
    activeNav?: 'dashboard' | 'databases' | 'activity'
    studioContext?: StudioContext | null
  }>(),
  {
    planLabel: 'Free',
    activeNav: 'dashboard',
    studioContext: null,
  },
)

const logout = (): void => {
  router.post('/logout')
}
</script>

<template>
  <div class="min-h-screen bg-[var(--background)] text-[var(--foreground)]">
    <header class="sticky top-0 z-10 border-b border-[var(--border)] bg-[var(--card)]">
      <div class="mx-auto flex h-14 max-w-[1440px] items-center justify-between gap-4 px-5 sm:px-6 lg:px-8">
        <div class="flex min-w-0 items-center gap-6">
          <Link href="/" class="shrink-0 text-[15px] tracking-[-0.01em] text-[var(--foreground)]">
            utomo.app
          </Link>

          <nav aria-label="Primary navigation" class="hidden items-center gap-1 sm:flex">
            <Link
              href="/"
              class="rounded-[6px] px-3 py-1.5 text-[13px] transition-colors"
              :class="
                activeNav === 'dashboard'
                  ? 'bg-[var(--muted)] text-[var(--foreground)]'
                  : 'text-[var(--muted-foreground)] hover:bg-[var(--accent)] hover:text-[var(--foreground)]'
              "
            >
              Dashboard
            </Link>
            <Link
              href="/#databases"
              class="rounded-[6px] px-3 py-1.5 text-[13px] transition-colors"
              :class="
                activeNav === 'databases'
                  ? 'bg-[var(--muted)] text-[var(--foreground)]'
                  : 'text-[var(--muted-foreground)] hover:bg-[var(--accent)] hover:text-[var(--foreground)]'
              "
            >
              Databases
            </Link>
            <Link
              href="/#activity"
              class="rounded-[6px] px-3 py-1.5 text-[13px] transition-colors"
              :class="
                activeNav === 'activity'
                  ? 'bg-[var(--muted)] text-[var(--foreground)]'
                  : 'text-[var(--muted-foreground)] hover:bg-[var(--accent)] hover:text-[var(--foreground)]'
              "
            >
              Activity
            </Link>
          </nav>

          <div
            v-if="studioContext"
            class="flex min-w-0 items-center gap-2 border-l border-[var(--border)] pl-4"
          >
            <span class="truncate font-mono text-[12px] text-[var(--foreground)]">
              {{ studioContext.logicalName }}
            </span>
            <span class="shrink-0 text-[11px] tabular-nums text-[var(--muted-foreground)]">
              gen {{ studioContext.generation }}
            </span>
            <StatusBadge :badge="studioContext.badge" />
          </div>
        </div>

        <div class="flex shrink-0 items-center gap-3">
          <span
            class="rounded-full bg-[var(--muted)] px-2.5 py-0.5 text-[11px] tracking-[0.02em] text-[var(--muted-foreground)]"
          >
            {{ planLabel }}
          </span>
          <button type="button" class="vega-btn-secondary" @click="logout">
            Logout
          </button>
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-[1440px] px-5 py-6 sm:px-6 lg:px-8">
      <slot />
    </main>
  </div>
</template>
