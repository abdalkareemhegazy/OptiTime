<template>
  <AppDialog :open="open" :title="title" @close="$emit('cancel')">
    <div class="d-grid gap-3">
      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-translate"
        input-id="department-name-ar"
        :label="t(`${KEY}.fields.nameAr`)"
        :model-value="draft.name_ar"
        :placeholder="t(`${KEY}.fields.nameArPlaceholder.department`)"
        @update:model-value="$emit('update:nameAr', $event)"
      />

      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-fonts"
        input-id="department-name-en"
        :label="t(`${KEY}.fields.nameEn`)"
        :model-value="draft.name_en"
        :placeholder="t(`${KEY}.fields.nameEnPlaceholder.department`)"
        @update:model-value="$emit('update:nameEn', $event)"
      />

      <AppInputField
        :disabled="!canEdit"
        icon="bi bi-hash"
        input-id="department-code"
        :label="t(`${KEY}.fields.code`)"
        :model-value="draft.code"
        placeholder="mathematics"
        @update:model-value="$emit('update:code', $event)"
      />

      <div>
        <span class="form-label fw-semibold d-block">{{ t(`${KEY}.fields.icon`) }}</span>
        <OrgIconField
          :color="color"
          :disabled="!canEdit"
          :initials="initials"
          :model-value="draft.icon_url"
          @update:model-value="$emit('update:iconUrl', $event)"
        />
      </div>

      <AppCheckboxField
        :disabled="!canEdit"
        input-id="department-is-active"
        :label="t(`${KEY}.fields.active`)"
        :model-value="draft.is_active"
        @update:model-value="$emit('update:isActive', $event)"
      />

      <div class="d-flex justify-content-end gap-2 pt-2">
        <AppButton variant="outline" @click="$emit('cancel')">
          {{ t('common.actions.close') }}
        </AppButton>
        <AppButton :disabled="!canEdit" @click="$emit('save')">
          {{ isEditing ? t(`${KEY}.save`) : t(`${KEY}.create.department`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * The short form for adding a department to the faculty already chosen on
 * another screen. The full editor lives on the organization page.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCheckboxField from '@/components/common/AppCheckboxField.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppInputField from '@/components/common/AppInputField.vue'
import { DEFAULT_FACULTY_COLOR, initialsOf } from '@/features/organization/lib/orgStructure'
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
  'update:iconUrl',
  'update:isActive',
])

const { t, locale } = useI18n()
const color = DEFAULT_FACULTY_COLOR

const title = computed(() => t(`${KEY}.titles.department.${props.isEditing ? 'edit' : 'create'}`))
const initials = computed(() =>
  initialsOf(
    locale.value === 'ar'
      ? props.draft.name_ar || props.draft.name_en
      : props.draft.name_en || props.draft.name_ar,
  ),
)
</script>
