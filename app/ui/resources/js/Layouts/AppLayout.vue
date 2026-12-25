<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { csrfHeaders } from '@/lib/csrf'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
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
  router.post('/logout', {}, { headers: csrfHeaders() })
}
</script>

<template>
  <div class="min-h-screen bg-background text-foreground">
    <header class="sticky top-0 z-10 border-b border-border bg-card">
      <div class="mx-auto flex h-14 max-w-[1440px] items-center justify-between gap-4 px-5 sm:px-6 lg:px-8">
        <div class="flex min-w-0 items-center gap-6">
          <Link href="/" class="shrink-0 text-sm tracking-[-0.01em] text-foreground">
            utomo.app
          </Link>

          <nav aria-label="Primary navigation" class="hidden items-center gap-1 sm:flex">
            <Link
              href="/"
              class="rounded-md px-3 py-1.5 text-sm transition-colors"
              :class="
                activeNav === 'dashboard'
                  ? 'bg-muted text-foreground'
                  : 'text-muted-foreground hover:bg-accent hover:text-foreground'
              "
            >
              Dashboard
            </Link>
            <Link
              href="/#databases"
              class="rounded-md px-3 py-1.5 text-sm transition-colors"
              :class="
                activeNav === 'databases'
                  ? 'bg-muted text-foreground'
                  : 'text-muted-foreground hover:bg-accent hover:text-foreground'
              "
            >
              Databases
            </Link>
            <Link
              href="/#activity"
              class="rounded-md px-3 py-1.5 text-sm transition-colors"
              :class="
                activeNav === 'activity'
                  ? 'bg-muted text-foreground'
                  : 'text-muted-foreground hover:bg-accent hover:text-foreground'
              "
            >
              Activity
            </Link>
          </nav>

          <div
            v-if="studioContext"
            class="flex min-w-0 items-center gap-2 border-l border-border pl-4"
          >
            <span class="truncate font-mono text-xs text-foreground">
              {{ studioContext.logicalName }}
            </span>
            <span class="shrink-0 text-xs tabular-nums text-muted-foreground">
              gen {{ studioContext.generation }}
            </span>
            <StatusBadge :badge="studioContext.badge" />
          </div>
        </div>

        <div class="flex shrink-0 items-center gap-3">
          <Badge variant="secondary">{{ planLabel }}</Badge>
          <Button variant="outline" size="sm" @click="logout">
            Logout
          </Button>
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-[1440px] px-5 py-6 sm:px-6 lg:px-8">
      <slot />
    </main>
  </div>
</template>
