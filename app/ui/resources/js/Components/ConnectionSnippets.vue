<script setup lang="ts">
import { computed, ref } from 'vue'
import { buildConnectionSnippets, type SnippetConnection, type SnippetLang } from '@/lib/snippets'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import CopyButton from './CopyButton.vue'

const props = defineProps<{
  connection: SnippetConnection
}>()

const activeLang = ref<SnippetLang>('node')
const snippets = computed(() => buildConnectionSnippets(props.connection))
</script>

<template>
  <Tabs v-model="activeLang" class="flex flex-col gap-3">
    <div class="overflow-x-auto">
      <TabsList class="inline-flex w-auto min-w-full justify-start sm:min-w-0">
        <TabsTrigger v-for="snippet in snippets" :key="snippet.id" :value="snippet.id">
          {{ snippet.label }}
        </TabsTrigger>
      </TabsList>
    </div>

    <TabsContent v-for="snippet in snippets" :key="snippet.id" :value="snippet.id" class="mt-0 flex flex-col gap-2">
      <div
        v-if="snippet.install"
        class="flex items-center justify-between gap-2 rounded-md bg-muted px-3 py-1.5"
      >
        <code class="truncate font-mono text-xs text-muted-foreground">{{ snippet.install }}</code>
        <CopyButton :value="snippet.install" :label="`Copy ${snippet.label} install command`" />
      </div>

      <div class="relative rounded-lg border border-border bg-muted/60">
        <div class="absolute top-2 right-2">
          <CopyButton :value="snippet.code" :label="`Copy ${snippet.label} snippet`" />
        </div>
        <pre class="overflow-x-auto p-4 pr-12 font-mono text-xs leading-[18px] text-foreground"><code>{{ snippet.code }}</code></pre>
      </div>
    </TabsContent>
  </Tabs>
</template>
