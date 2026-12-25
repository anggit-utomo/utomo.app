<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { AlertTriangle, CheckCircle2, X } from 'lucide-vue-next'
import {
  dismissProvisioningJob,
  openJobCredential,
  provisioningJobs,
} from '@/lib/provisioningStore'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Spinner } from '@/components/ui/spinner'
</script>

<template>
  <div
    v-if="provisioningJobs.length > 0"
    class="pointer-events-none fixed right-6 bottom-6 z-30 flex w-[420px] max-w-[calc(100vw-2rem)] flex-col gap-3"
    aria-live="polite"
  >
    <aside
      v-for="job in provisioningJobs"
      :key="job.id"
      role="status"
      :aria-label="`Database status for ${job.logicalName}`"
      class="pointer-events-auto flex flex-col overflow-hidden rounded-lg border border-border bg-card shadow-menu"
    >
      <!-- Header (matches Stitch Screen D) -->
      <header class="flex items-center justify-between gap-3 border-b border-border px-5 py-3.5">
        <h2 class="text-base text-foreground">
          {{
            job.status === 'creating'
              ? 'Creating PostgreSQL database'
              : job.status === 'ready'
                ? 'Database ready'
                : 'Database needs attention'
          }}
        </h2>
        <Button
          v-if="job.status !== 'creating'"
          type="button"
          variant="ghost"
          size="icon"
          :aria-label="`Dismiss status for ${job.logicalName}`"
          class="size-7 shrink-0"
          @click="dismissProvisioningJob(job.id)"
        >
          <X class="size-4" />
        </Button>
      </header>

      <!-- Body: readonly Database name + single calm status row -->
      <div class="flex flex-col gap-4 p-5">
        <div class="flex flex-col gap-1.5">
          <span class="text-xs text-muted-foreground">Database name</span>
          <Input
            :model-value="job.logicalName"
            readonly
            class="bg-muted font-mono text-xs text-foreground"
          />
          <span class="text-[11px] text-muted-foreground">
            {{
              job.status === 'creating'
                ? 'You can click other pages while setup runs in the background.'
                : job.status === 'ready'
                  ? 'Initial v1 password is ready to view once and download.'
                  : job.error
            }}
          </span>
        </div>

        <div class="flex items-center gap-2 rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground">
          <Spinner v-if="job.status === 'creating'" class="shrink-0" />
          <CheckCircle2 v-else-if="job.status === 'ready'" class="size-4 shrink-0 text-emerald-700" />
          <AlertTriangle v-else class="size-4 shrink-0 text-destructive" />
          <span class="truncate">
            <template v-if="job.status === 'creating'">Creating {{ job.logicalName }}…</template>
            <template v-else-if="job.status === 'ready'">{{ job.logicalName }} is ready</template>
            <template v-else>Provisioning failed</template>
          </span>
        </div>
      </div>

      <!-- Footer (matches Stitch Screen D) -->
      <footer class="flex items-center justify-end gap-2 border-t border-border bg-background px-5 py-3">
        <template v-if="job.status === 'creating'">
          <Button type="button" variant="outline" size="sm" disabled>
            Running…
          </Button>
        </template>
        <template v-else-if="job.status === 'ready'">
          <Button as-child variant="outline" size="sm">
            <Link :href="`/databases/${job.id}`">Open database</Link>
          </Button>
          <Button v-if="job.credential" size="sm" @click="openJobCredential(job.id)">
            View password
          </Button>
        </template>
        <template v-else>
          <Button type="button" variant="outline" size="sm" @click="dismissProvisioningJob(job.id)">
            Dismiss
          </Button>
        </template>
      </footer>
    </aside>
  </div>
</template>
