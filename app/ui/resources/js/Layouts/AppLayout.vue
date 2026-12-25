<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { Menu, X } from 'lucide-vue-next'
import { ref } from 'vue'
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { Toaster } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { dismissGlobalCredential, globalCredential } from '@/lib/provisioningStore'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import OneTimeCredentialModal from '../Components/OneTimeCredentialModal.vue'
import ProvisioningStatusCard from '../Components/ProvisioningStatusCard.vue'
import StatusBadge from '../Components/StatusBadge.vue'

interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning' | 'destructive'
  description: string
}

interface StudioContext {
  logicalName: string
  generation: number
  badge: BadgeMeta
}

type NavKey = 'dashboard' | 'databases' | 'activity' | 'members'

withDefaults(
  defineProps<{
    planLabel?: string
    activeNav?: NavKey
    studioContext?: StudioContext | null
  }>(),
  {
    planLabel: 'Free',
    activeNav: 'dashboard',
    studioContext: null,
  },
)

const mobileMenuOpen = ref(false)

const navItems: Array<{ key: NavKey; label: string; href: string }> = [
  { key: 'dashboard', label: 'Dashboard', href: '/' },
  { key: 'databases', label: 'Databases', href: '/databases' },
  { key: 'activity', label: 'Activity', href: '/activity' },
  { key: 'members', label: 'Members', href: '/members' },
]

const logout = (): void => {
  mobileMenuOpen.value = false
  router.post('/logout', {}, { headers: csrfHeaders() })
}
</script>

<template>
  <div class="min-h-screen bg-background text-foreground">
    <header class="sticky top-0 z-20 border-b border-border bg-card">
      <div class="mx-auto flex h-14 max-w-[1440px] items-center justify-between gap-4 px-5 sm:px-6 lg:px-8">
        <div class="flex min-w-0 items-center gap-3 sm:gap-6">
          <Button
            type="button"
            variant="ghost"
            size="icon"
            aria-label="Open navigation menu"
            class="min-h-[44px] min-w-[44px] md:hidden"
            @click="mobileMenuOpen = true"
          >
            <Menu class="size-5" />
          </Button>

          <Link href="/" class="shrink-0 text-sm tracking-[-0.01em] text-foreground">
            utomo.app
          </Link>

          <nav aria-label="Primary navigation" class="hidden items-center gap-1 md:flex">
            <Link
              v-for="item in navItems"
              :key="item.key"
              :href="item.href"
              class="rounded-md px-3 py-1.5 text-sm transition-colors"
              :class="
                activeNav === item.key
                  ? 'bg-muted text-foreground'
                  : 'text-muted-foreground hover:bg-accent hover:text-foreground'
              "
            >
              {{ item.label }}
            </Link>
          </nav>

          <div
            v-if="studioContext"
            class="hidden min-w-0 items-center gap-2 border-l border-border pl-4 md:flex"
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
          <Button variant="outline" size="sm" class="hidden md:inline-flex" @click="logout">
            Logout
          </Button>
        </div>
      </div>
    </header>

    <!-- Mobile slide-over drawer -->
    <DialogRoot :open="mobileMenuOpen" @update:open="mobileMenuOpen = $event">
      <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]" />
        <DialogContent
          class="fixed inset-y-0 left-0 z-50 flex w-[280px] max-w-[85vw] flex-col gap-6 bg-card p-5 shadow-modal"
        >
          <div class="flex items-center justify-between">
            <DialogTitle class="text-sm text-foreground">utomo.app</DialogTitle>
            <DialogClose as-child>
              <Button type="button" variant="ghost" size="icon" aria-label="Close navigation menu">
                <X class="size-4" />
              </Button>
            </DialogClose>
          </div>

          <nav aria-label="Mobile navigation" class="flex flex-col gap-1">
            <Link
              v-for="item in navItems"
              :key="item.key"
              :href="item.href"
              class="flex min-h-[44px] items-center rounded-md px-3 text-sm transition-colors"
              :class="
                activeNav === item.key
                  ? 'bg-muted text-foreground'
                  : 'text-muted-foreground hover:bg-accent hover:text-foreground'
              "
              @click="mobileMenuOpen = false"
            >
              {{ item.label }}
            </Link>
          </nav>

          <div class="mt-auto flex flex-col gap-3 border-t border-border pt-4">
            <div class="flex items-center justify-between text-xs text-muted-foreground">
              <span>Plan</span>
              <Badge variant="secondary">{{ planLabel }}</Badge>
            </div>
            <Button variant="outline" class="min-h-[44px] w-full" @click="logout">
              Logout
            </Button>
          </div>
        </DialogContent>
      </DialogPortal>
    </DialogRoot>

    <main class="mx-auto max-w-[1440px] px-5 py-6 sm:px-6 lg:px-8">
      <slot />
    </main>

    <ProvisioningStatusCard />
    <OneTimeCredentialModal :credential="globalCredential" @dismiss="dismissGlobalCredential" />
    <Toaster position="bottom-left" :toast-options="{ style: { background: 'var(--card)', color: 'var(--foreground)' } }" />
  </div>
</template>
