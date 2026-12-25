<script setup lang="ts">
import { sql, PostgreSQL } from '@codemirror/lang-sql'
import { Compartment, EditorState } from '@codemirror/state'
import { EditorView, keymap } from '@codemirror/view'
import { basicSetup } from 'codemirror'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps<{
  modelValue: string
  disabled?: boolean
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
  run: []
}>()

const container = ref<HTMLDivElement | null>(null)
const editableCompartment = new Compartment()
let view: EditorView | null = null

const vegaTheme = EditorView.theme({
  '&': {
    backgroundColor: 'var(--card)',
    color: 'var(--foreground)',
    fontFamily: '"Paper Mono Variable", ui-monospace, SFMono-Regular, Menlo, monospace',
    fontSize: '12px',
    lineHeight: '18px',
    borderRadius: '8px',
  },
  '.cm-content': {
    padding: '12px 0',
    minHeight: '160px',
  },
  '.cm-gutters': {
    backgroundColor: 'var(--muted)',
    color: 'var(--muted-foreground)',
    borderRight: '1px solid var(--border)',
    borderTopLeftRadius: '8px',
    borderBottomLeftRadius: '8px',
  },
  '&.cm-focused': {
    outline: '2px solid var(--ring)',
    outlineOffset: '1px',
  },
})

onMounted(() => {
  if (!container.value) return

  const state = EditorState.create({
    doc: props.modelValue,
    extensions: [
      basicSetup,
      sql({ dialect: PostgreSQL }),
      vegaTheme,
      keymap.of([
        {
          key: 'Mod-Enter',
          run: () => {
            emit('run')
            return true
          },
        },
      ]),
      EditorView.updateListener.of((update) => {
        if (update.docChanged) {
          emit('update:modelValue', update.state.doc.toString())
        }
      }),
      editableCompartment.of(EditorView.editable.of(!props.disabled)),
    ],
  })

  view = new EditorView({ state, parent: container.value })
})

watch(
  () => props.modelValue,
  (next) => {
    if (!view) return
    const current = view.state.doc.toString()
    if (current !== next) {
      view.dispatch({
        changes: { from: 0, to: current.length, insert: next },
      })
    }
  },
)

watch(
  () => props.disabled,
  (disabled) => {
    if (!view) return
    view.dispatch({
      effects: editableCompartment.reconfigure(EditorView.editable.of(!disabled)),
    })
  },
)

onBeforeUnmount(() => {
  view?.destroy()
  view = null
})
</script>

<template>
  <div ref="container" class="field-surface overflow-hidden rounded-[8px]" />
</template>
