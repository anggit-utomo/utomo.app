<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import { ArrowLeft, Menu } from '@lucide/vue'
import { ref } from 'vue'
import { csrfHeaders } from '@/lib/csrf'
import { dismissGlobalCredential, globalCredential } from '@/lib/provisioningStore'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Separator } from '@/components/ui/separator'
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { Toaster } from '@/components/ui/sonner'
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
    <header class="sticky top-0 z-20 border-b-[0.5px] border-border bg-card">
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
            <Menu />
          </Button>

          <Link href="/" class="shrink-0 text-sm tracking-[-0.01em] text-foreground">
            utomo.app
          </Link>

          <nav aria-label="Primary navigation" class="hidden items-center gap-1 md:flex">
            <Link
              v-for="item in navItems"
              :key="item.key"
              :href="item.href"
              :aria-current="activeNav === item.key ? 'page' : undefined"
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
        </div>

        <div class="flex shrink-0 items-center gap-3">
          <Badge variant="secondary">{{ planLabel }}</Badge>
          <Button variant="outline" size="sm" class="hidden md:inline-flex" @click="logout">
            Logout
          </Button>
        </div>
      </div>

      <!-- Row 2: Dedicated Database Context / Studio bar (shown only when needed) -->
      <div
        v-if="studioContext || $slots['context-bar']"
        data-slot="context-bar"
        class="border-t-[0.5px] border-border bg-card"
      >
        <div class="mx-auto flex min-h-12 max-w-[1440px] flex-wrap items-center justify-between gap-3 px-5 py-1.5 sm:px-6 lg:px-8">
          <div v-if="studioContext" class="flex min-w-0 items-center gap-2">
            <Link
              href="/databases"
              class="inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-1 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
            >
              <ArrowLeft class="size-3.5" />
              <span>Databases</span>
            </Link>
            <Separator orientation="vertical" class="h-4" />
            <span class="truncate font-mono text-xs text-foreground">
              {{ studioContext.logicalName }}
            </span>
            <StatusBadge :badge="studioContext.badge" />
          </div>

          <div v-if="$slots['context-bar']" class="flex flex-1 flex-wrap items-center justify-between gap-3 md:justify-end">
            <slot name="context-bar" />
          </div>
        </div>
      </div>
    </header>

    <!-- Mobile slide-over drawer -->
    <Sheet :open="mobileMenuOpen" @update:open="mobileMenuOpen = $event">
      <SheetContent side="left" class="w-[280px] max-w-[85vw] gap-6 p-5">
        <SheetHeader class="p-0">
          <SheetTitle class="text-sm text-foreground">utomo.app</SheetTitle>
        </SheetHeader>

        <nav aria-label="Mobile navigation" class="flex flex-col gap-1">
          <Link
            v-for="item in navItems"
            :key="item.key"
            :href="item.href"
            :aria-current="activeNav === item.key ? 'page' : undefined"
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

        <div class="mt-auto flex flex-col gap-3 border-t-[0.5px] border-border pt-4">
          <div class="flex items-center justify-between text-xs text-muted-foreground">
            <span>Plan</span>
            <Badge variant="secondary">{{ planLabel }}</Badge>
          </div>
          <Button variant="outline" class="min-h-[44px] w-full" @click="logout">
            Logout
          </Button>
        </div>
      </SheetContent>
    </Sheet>

    <main class="mx-auto max-w-[1440px] px-5 py-6 sm:px-6 lg:px-8">
      <slot />
    </main>

    <ProvisioningStatusCard />
    <OneTimeCredentialModal :credential="globalCredential" @dismiss="dismissGlobalCredential" />
    <Toaster position="bottom-left" />
  </div>
</template>
