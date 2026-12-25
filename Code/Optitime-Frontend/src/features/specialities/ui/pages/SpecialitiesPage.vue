<template>
  <div class="ot-page">
    <SpecialitiesHead @create="editor.openCreate()" />

    <div class="ot-register">
      <section class="ot-paper" :aria-label="t(`${KEY}.title`)">
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :facets="facets"
          :placeholder="t(`${KEY}.search`)"
          :shown="counted(`${KEY}.shown`, visible.length, { zero: true })"
          @clear="clear"
          @pick="pick"
          @remove="shown[$event] = ''"
        />
        <SpecialitiesList @create="editor.openCreate()" />
      </section>
    </div>
  </div>

  <SpecialityDetails
    :busy="Boolean(actions.switching.value)"
    :view="openView"
    @active="actions.setActive"
    @delete="actions.ask"
    @edit="editor.openEdit"
  />
  <SpecialityFile v-if="can.create.value || can.update.value" :editor="editor" />
  <SpecialityAsk :actions="actions" />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterBar from '@/components/register/RegisterBar.vue'
import { useSpecialityActions } from '@/features/specialities/model/composables/useSpecialityActions'
import { useSpecialityEditor } from '@/features/specialities/model/composables/useSpecialityEditor'
import { useSpecialityRegister } from '@/features/specialities/model/composables/useSpecialityRegister'
import SpecialityAsk from '@/features/specialities/ui/components/SpecialityAsk.vue'
import SpecialityDetails from '@/features/specialities/ui/components/details/SpecialityDetails.vue'
import SpecialityFile from '@/features/specialities/ui/components/file/SpecialityFile.vue'
import SpecialitiesHead from '@/features/specialities/ui/components/register/SpecialitiesHead.vue'
import SpecialitiesList from '@/features/specialities/ui/components/register/SpecialitiesList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The specialities teachers are filed under. The head answers whether any
 * switched off still has teachers, or any offered has none; the table holds
 * them, those offered first; one pressed opens beside it with where its
 * teachers teach. Deleting one with teachers moves them first.
 */
const KEY = 'pages.specialities'

const { t } = useI18n()
const counted = useCounted()

const { can, views, shown, asking, clear, pick, visible, openView, facets } =
  useSpecialityRegister()
const actions = useSpecialityActions(views)
const editor = useSpecialityEditor({
  views,
  onSaved: (id) => {
    shown.open = id
    actions.followed()
  },
})

const NARROWED = {
  q: (words) => words,
  state: (key) => t(`${KEY}.figures.${key}`),
  college: (id) => facets.value[0].choices.find((one) => one.value === id)?.label,
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key] && NARROWED[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) }))
    .filter((chip) => chip.text),
)
</script>
