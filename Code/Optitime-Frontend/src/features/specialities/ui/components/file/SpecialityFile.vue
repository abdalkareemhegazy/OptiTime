<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-bookmark-star"
    :part-of="() => 'card'"
    :parts="parts"
    :title="localName(editor.draft) || t(`${KEY}.untitled`)"
  >
    <template v-if="editor.view" #chips>
      <span class="re__chip" dir="ltr">{{ editor.view.code }}</span>
      <span class="re__chip">{{ teachers(editor.view) }}</span>
    </template>

    <template #card>
      <div class="ot-form">
        <p v-if="editor.stranding" class="ot-note is-warning" role="status">
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ editor.stranding }}
        </p>
        <section class="ot-form__group">
          <header class="ot-form__head">
            <h3 class="ot-form__title">{{ t(`${KEY}.group`) }}</h3>
            <p class="ot-form__hint">{{ t(`${KEY}.groupHint`) }}</p>
          </header>
          <SpecialityFields :draft="editor.draft" :errors="editor.errors" @set="editor.setField" />
        </section>
      </div>
    </template>
  </AppFilePanel>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'
import SpecialityFields from '@/features/specialities/ui/components/file/SpecialityFields.vue'
import { localName } from '@/lib/names'

/** A speciality's file, to make or change it: its code, its names, and whether it is offered. */
const KEY = 'pages.specialities.file'

defineProps({
  /** The reactive object useSpecialityEditor returns. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const { teachers } = useSpecialityWords()
const parts = [{ key: 'card', label: '' }]
</script>
