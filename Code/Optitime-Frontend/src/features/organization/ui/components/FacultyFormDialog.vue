<template>
  <AppDialog :open="open" :title="title" @close="$emit('cancel')">
    <div class="d-grid gap-3">
      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-translate"
        input-id="faculty-name-ar"
        :label="t(`${KEY}.fields.nameAr`)"
        :model-value="draft.name_ar"
        :placeholder="t(`${KEY}.fields.nameArPlaceholder.faculty`)"
        @update:model-value="$emit('update:nameAr', $event)"
      />

      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-fonts"
        input-id="faculty-name-en"
        :label="t(`${KEY}.fields.nameEn`)"
        :model-value="draft.name_en"
        :placeholder="t(`${KEY}.fields.nameEnPlaceholder.faculty`)"
        @update:model-value="$emit('update:nameEn', $event)"
      />

      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-hash"
        input-id="faculty-code"
        :label="t(`${KEY}.fields.code`)"
        :model-value="draft.code"
        placeholder="applied_sciences"
        @update:model-value="$emit('update:code', $event)"
      />

      <div class="row g-3">
        <div class="col-12 col-sm-6">
          <AppInputField
            :disabled="!canEdit"
            icon="bi bi-layers"
            input-id="faculty-studying-level"
            input-type="number"
            :label="t(`${KEY}.fields.years`)"
            :model-value="String(draft.studying_level ?? 1)"
            @update:model-value="$emit('update:studyingLevel', $event)"
          />
        </div>
        <div class="col-12 col-sm-6">
          <AppInputField
            :disabled="!canEdit"
            icon="bi bi-mortarboard"
            input-id="faculty-graduation-hours"
            input-type="number"
            :label="t(`${KEY}.fields.hours`)"
            :model-value="String(draft.graduation_hours ?? 0)"
            @update:model-value="$emit('update:graduationHours', $event)"
          />
        </div>
      </div>

      <div>
        <span class="form-label fw-semibold d-block">{{ t(`${KEY}.fields.color`) }}</span>
        <AppSwatchPicker
          :custom-label="t(`${KEY}.fields.colorCustom`)"
          :disabled="!canEdit"
          :label="t(`${KEY}.fields.color`)"
          :model-value="safeColor(draft.color)"
          :palette="ORG_PALETTE"
          @update:model-value="$emit('update:color', $event)"
        />
      </div>

      <div>
        <span class="form-label fw-semibold d-block">{{ t(`${KEY}.fields.icon`) }}</span>
        <OrgIconField
          :color="safeColor(draft.color)"
          :disabled="!canEdit"
          :initials="initials"
          :model-value="draft.icon_url"
          @update:model-value="$emit('update:iconUrl', $event)"
        />
      </div>

      <AppCheckboxField
        :disabled="!canEdit"
        input-id="faculty-is-active"
        :label="t(`${KEY}.fields.active`)"
        :model-value="draft.is_active"
        @update:model-value="$emit('update:isActive', $event)"
      />

      <div class="d-flex justify-content-end gap-2 pt-2">
        <AppButton variant="outline" @click="$emit('cancel')">
          {{ t('common.actions.close') }}
        </AppButton>
        <AppButton :disabled="!canEdit" @click="$emit('save')">
          {{ isEditing ? t(`${KEY}.save`) : t(`${KEY}.create.faculty`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * The short form for adding a faculty without leaving another screen: the
 * instructor and user pages open it when someone types a faculty that does not
 * exist yet. The full editor lives on the organization page.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCheckboxField from '@/components/common/AppCheckboxField.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppInputField from '@/components/common/AppInputField.vue'
import AppSwatchPicker from '@/components/common/AppSwatchPicker.vue'
import { ORG_PALETTE, initialsOf, safeColor } from '@/features/organization/lib/orgStructure'
import OrgIconField from '@/features/organization/ui/components/OrgIconField.vue'

const KEY = 'pages.organization.editor'

const props = defineProps({
  open: { type: Boolean, default: false },
  isEditing: { type: Boolean, default: false },
  draft: { type: Object, required: true },
  canEdit: { type: Boolean, default: true },
})

defineEmits([
  'cancel',
  'save',
  'update:code',
  'update:nameAr',
  'update:nameEn',
  'update:graduationHours',
  'update:studyingLevel',
  'update:color',
  'update:iconUrl',
  'update:isActive',
])

const { t, locale } = useI18n()

const title = computed(() => t(`${KEY}.titles.faculty.${props.isEditing ? 'edit' : 'create'}`))
const initials = computed(() =>
  initialsOf(
    locale.value === 'ar'
      ? props.draft.name_ar || props.draft.name_en
      : props.draft.name_en || props.draft.name_ar,
  ),
)
</script>
