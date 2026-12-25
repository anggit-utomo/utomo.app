<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { AlertTriangle, CheckCircle2, X } from 'lucide-vue-next'
import {
  cancelPendingProvisioning,
  dismissProvisioningJob,
  openJobCredential,
  provisioningJobs,
  scheduleAutoDismiss,
} from '@/lib/provisioningStore'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
</script>

<template>
  <TransitionGroup
    tag="div"
    name="toast-card"
    class="pointer-events-none fixed right-4 bottom-4 z-30 flex w-[calc(100vw-2rem)] max-w-[360px] flex-col gap-2"
    aria-live="polite"
  >
    <div
      v-for="job in provisioningJobs"
      :key="job.clientKey"
      class="pointer-events-auto flex flex-col gap-3 rounded-lg bg-card p-4 shadow-menu"
    >
      <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 items-start gap-2.5">
          <Spinner v-if="job.status === 'pending_delay' || job.status === 'creating'" class="mt-0.5 shrink-0" />
          <CheckCircle2 v-else-if="job.status === 'ready'" class="mt-0.5 size-4 shrink-0 text-emerald-700" />
          <AlertTriangle v-else class="mt-0.5 size-4 shrink-0 text-destructive" />

          <div class="flex min-w-0 flex-col gap-0.5">
            <span class="truncate text-sm text-foreground">
              <template v-if="job.status === 'pending_delay'">
                Creating <span class="font-mono">{{ job.logicalName }}</span> in <span class="tabular-nums">{{ job.secondsLeft }}s</span>…
              </template>
              <template v-else-if="job.status === 'creating'">
                Creating <span class="font-mono">{{ job.logicalName }}</span>…
              </template>
              <template v-else-if="job.status === 'ready'">
                <span class="font-mono">{{ job.logicalName }}</span> is ready
              </template>
              <template v-else>
                <span class="font-mono">{{ job.logicalName }}</span> needs attention
              </template>
            </span>

            <span class="text-xs text-muted-foreground">
              <template v-if="job.status === 'pending_delay'">
                Click Cancel before countdown finishes to abort.
              </template>
              <template v-else-if="job.status === 'creating'">
                You can keep using other pages while we finish setup.
              </template>
              <template v-else-if="job.status === 'ready'">
                {{ job.error || 'One-time password is ready to view and download.' }}
              </template>
              <template v-else>
                {{ job.error }}
              </template>
            </span>
          </div>
        </div>

        <Button
          v-if="job.status === 'ready' || job.status === 'failed'"
          type="button"
          variant="ghost"
          size="icon"
          :aria-label="`Dismiss status for ${job.logicalName}`"
          class="-mt-1 -mr-1 shrink-0"
          @click="dismissProvisioningJob(job.id)"
        >
          <X class="size-3.5" />
        </Button>
      </div>

      <div v-if="job.status === 'pending_delay' || job.status === 'creating'" class="flex justify-end">
        <Button
          type="button"
          variant="outline"
          size="sm"
          :disabled="job.status === 'creating'"
          @click="cancelPendingProvisioning(job.id)"
        >
          Cancel
        </Button>
      </div>

      <div v-else-if="job.status === 'ready'" class="flex flex-wrap items-center justify-end gap-2">
        <Button as-child variant="outline" size="sm">
          <Link :href="`/databases/${job.id}`" @click="scheduleAutoDismiss(job.id, 4000)">
            Open database
          </Link>
        </Button>
        <Button v-if="job.credential" size="sm" @click="openJobCredential(job.id)">
          View password
        </Button>
      </div>
    </div>
  </TransitionGroup>
</template>

<style scoped>
.toast-card-enter-active,
.toast-card-leave-active,
.toast-card-move {
  transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), opacity 180ms cubic-bezier(0.23, 1, 0.32, 1);
}

.toast-card-enter-from,
.toast-card-leave-to {
  opacity: 0;
  transform: translateY(12px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
  .toast-card-enter-active,
  .toast-card-leave-active,
  .toast-card-move {
    transition: opacity 150ms linear;
  }

  .toast-card-enter-from,
  .toast-card-leave-to {
    transform: none;
  }
}
</style>
