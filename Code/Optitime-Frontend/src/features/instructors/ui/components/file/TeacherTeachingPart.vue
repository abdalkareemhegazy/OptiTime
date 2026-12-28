<template>
  <div class="ot-form">
    <p v-if="editor.reading" class="ot-note">
      <i class="bi bi-hourglass-split" aria-hidden="true"></i>{{ t(`${KEY}.reading`) }}
    </p>

    <!-- What they are -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.rank`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppSelectField
          icon="bi bi-mortarboard"
          :hint="
            usual ? t(`${PROFILE}.fields.rankHint`, usual) : t(`${PROFILE}.fields.rankNoneHint`)
          "
          :label="t(`${PROFILE}.fields.rank`)"
          :model-value="editor.draft.academic_rank"
          @update:model-value="editor.setRank($event)"
        >
          <option value="">{{ t(`${PROFILE}.fields.none`) }}</option>
          <option v-for="rank in ranks" :key="rank.key" :value="rank.key">
            {{ t(`${PROFILE}.ranks.${rank.key}`) }}
          </option>
        </AppSelectField>
        <AppSelectField
          :disabled="Boolean(highest)"
          :hint="highest ? t(`${KEY}.degrees.highestHint`) : ''"
          icon="bi bi-award"
          :label="t(`${PROFILE}.fields.degree`)"
          :model-value="highest || editor.draft.highest_degree"
          @update:model-value="editor.setField('highest_degree', $event)"
        >
          <option value="">{{ t(`${PROFILE}.fields.none`) }}</option>
          <option v-for="degree in degrees" :key="degree" :value="degree">
            {{ t(`${PROFILE}.degrees.${degree}`) }}
          </option>
        </AppSelectField>
      </div>
    </section>

    <!-- What they teach -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.field`) }}</h3>
      </header>
      <SpecializationField :editor="editor" />
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.specialization_ar"
          :label="t(`${PROFILE}.fields.specializationAr`)"
          :maxlength="200"
          :model-value="editor.draft.specialization_ar"
          optional
          :placeholder="t(`${PROFILE}.fields.specializationArPlaceholder`)"
          @update:model-value="editor.setField('specialization_ar', $event)"
        />
        <AppTextField
          :error="editor.errors.specialization_en"
          :label="t(`${PROFILE}.fields.specializationEn`)"
          ltr
          :maxlength="200"
          :model-value="editor.draft.specialization_en"
          optional
          :placeholder="t(`${PROFILE}.fields.specializationEnPlaceholder`)"
          @update:model-value="editor.setField('specialization_en', $event)"
        />
      </div>
    </section>

    <!-- Their week -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.week`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.weekHint`) }}</p>
      </header>
      <HoursFields :editor="editor" />
      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft.is_part_time"
          @update:model-value="editor.setField('is_part_time', $event)"
        />
        <span>
          <b>{{ t(`${PROFILE}.fields.partTime`) }}</b>
          <small>{{ t(`${PROFILE}.fields.partTimeHint`) }}</small>
        </span>
      </label>
      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft.can_proctor"
          @update:model-value="editor.setField('can_proctor', $event)"
        />
        <span>
          <b>{{ t(`${PROFILE}.fields.canProctor`) }}</b>
          <small>{{ t(`${PROFILE}.fields.canProctorHint`) }}</small>
        </span>
      </label>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { highestOf } from '@/features/instructors/lib/teacherDegrees'
import { rankHours } from '@/features/instructors/lib/teachingProfile'
import { useTeachersStore } from '@/features/instructors/model/stores/teachers.store'
import HoursFields from '@/features/instructors/ui/components/file/HoursFields.vue'
import SpecializationField from '@/features/instructors/ui/components/file/SpecializationField.vue'

/** A teacher's teaching: their rank and degrees, their field, and the week they were agreed to carry. */
const KEY = 'pages.teachers.file'
const PROFILE = 'pages.teachingProfile'

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const store = useTeachersStore()
const ranks = computed(() => store.options?.ranks ?? [])
const degrees = computed(() => store.options?.degrees ?? [])
const highest = computed(() => highestOf(props.editor.draft.degrees))
const usual = computed(() => rankHours(store.options, props.editor.draft.academic_rank))
</script>
