<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.title`) }}</h3>
      <p class="ot-form__hint">{{ t(`${KEY}.hint`) }}</p>
    </header>
    <div v-if="editor.draft.degrees?.length" class="degrees">
      <div class="ot-lines__heads" aria-hidden="true">
        <span>{{ t('pages.teachingProfile.fields.level') }}</span>
        <span class="is-rest">{{ t(`${KEY}.where`) }}</span>
      </div>
      <TransitionGroup tag="ol" name="ot-list" class="ot-lines">
        <DegreeLine
          v-for="(row, index) in editor.draft.degrees"
          :key="row.key"
          :countries="countries"
          :editor="editor"
          :index="index"
          :row="row"
        />
      </TransitionGroup>
    </div>
    <p v-else class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.none`) }}
    </p>
    <AppButton
      v-if="!editor.degreeLines.full"
      class="add"
      icon="bi bi-plus-lg"
      @click="editor.degreeLines.add()"
    >
      {{ t(`${KEY}.add`) }}
    </AppButton>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import DegreeLine from '@/features/instructors/ui/components/file/DegreeLine.vue'
import { useCountryGroups } from '@/lib/useCountryGroups'

/** The degrees a teacher holds, a line each; the highest of them is their highest degree. */
const KEY = 'pages.teachers.file.degrees'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
const countries = useCountryGroups()
</script>

<style scoped>
.degrees {
  --box: calc(var(--ot-line-box) * 1.7);
}

.add {
  justify-self: start;
}
</style>
