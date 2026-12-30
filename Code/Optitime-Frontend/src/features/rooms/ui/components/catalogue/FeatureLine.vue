<template>
  <AppLine
    class="feature"
    :class="{ 'is-off': off }"
    :begin="isNew ? 'input' : ''"
    :fixed="!isNew && !opens"
    :open="open"
    @toggle="emit('toggle')"
  >
    <template #before>
      <span class="ot-line__mark feature__mark" aria-hidden="true">
        <i :class="feature.icon || FEATURE_ICON"></i>
      </span>
    </template>

    <span class="ot-line__said">
      <b>{{ name }}</b>
      <small>{{ said }}</small>
    </span>

    <template v-if="!isNew" #after>
      <label v-if="catalogue.may.update" class="ot-switch">
        <AppToggleSwitch
          :disabled="Boolean(catalogue.switching)"
          :model-value="feature.is_active"
          @update:model-value="catalogue.setActive(feature, $event)"
        />
        <span
          ><b>{{ t(`${KEY}.offered`) }}</b
          ><span class="ot-visually-hidden">{{ name }}</span></span
        >
      </label>
      <span v-else-if="off" class="ot-badge is-plain">{{ t(`${KEY}.off`) }}</span>
    </template>

    <template #more>
      <template v-if="writes">
        <AppTextField
          class="is-words"
          :error="catalogue.errors.name_ar"
          :label="t(`${KEY}.fields.nameAr`)"
          :maxlength="FEATURE_NAME_MAX"
          :model-value="catalogue.draft.name_ar"
          rtl
          @update:model-value="catalogue.setField('name_ar', $event)"
        />
        <AppTextField
          class="is-words"
          :error="catalogue.errors.name_en"
          :label="t(`${KEY}.fields.nameEn`)"
          ltr
          :maxlength="FEATURE_NAME_MAX"
          :model-value="catalogue.draft.name_en"
          @update:model-value="catalogue.setField('name_en', $event)"
        />
        <AppTextField
          v-if="isNew"
          class="is-full"
          :error="catalogue.errors.key"
          :hint="t(`${KEY}.fields.keyHint`)"
          :label="t(`${KEY}.fields.key`)"
          ltr
          :maxlength="FEATURE_KEY_MAX"
          :model-value="catalogue.draft.key"
          @update:model-value="catalogue.setField('key', $event)"
        />
        <p v-else class="ot-form__hint is-full">
          {{ t(`${KEY}.keyKept`) }} <bdi class="ot-code">{{ feature.key }}</bdi>
        </p>
        <IconPicker
          class="is-full"
          :label="t(`${KEY}.fields.icon`)"
          :model-value="catalogue.draft.icon"
          @update:model-value="catalogue.setField('icon', $event)"
        />
      </template>

      <p v-if="catalogue.serverError" class="ot-note is-danger is-full" role="alert">
        <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ catalogue.serverError }}
      </p>

      <div class="ot-line__foot">
        <AppButton
          v-if="!isNew && catalogue.may.delete"
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="catalogue.ask(feature)"
        >
          {{ t(`${KEY}.delete`) }}
        </AppButton>
        <span class="ot-presses feature__presses">
          <AppButton size="small" variant="quiet" @click="catalogue.cancel()">
            {{ t(`common.actions.${writes ? 'cancel' : 'close'}`) }}
          </AppButton>
          <AppButton
            v-if="writes"
            :disabled="!catalogue.changed"
            icon="bi bi-check2"
            :loading="catalogue.saving"
            size="small"
            variant="primary"
            @click="catalogue.save()"
          >
            {{ t(`${KEY}.${isNew ? 'add' : 'save'}`) }}
          </AppButton>
        </span>
      </div>
    </template>
  </AppLine>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import {
  FEATURE_ICON,
  FEATURE_KEY_MAX,
  FEATURE_NAME_MAX,
} from '@/features/rooms/model/composables/useFeatureCatalogue'
import IconPicker from '@/features/rooms/ui/components/catalogue/IconPicker.vue'
import { factLine } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * One feature a room may offer, on its line: its icon, its name, its key and
 * how many rooms hold it, with the switch that offers it or not beside it.
 * Opened, its names and icon are written there; a new one is written the
 * same way at the foot of the list, its key made from its English name.
 */
const KEY = 'pages.roomsManagement.catalogue'

const props = defineProps({
  catalogue: { type: Object, required: true },
  /** The feature as it is kept, or the new one's draft. */
  feature: { type: Object, required: true },
  open: { type: Boolean, default: false },
  isNew: { type: Boolean, default: false },
})
const emit = defineEmits(['toggle'])

const { t, locale } = useI18n()
const counted = useCounted()

const off = computed(() => !props.isNew && !props.feature.is_active)
/** It opens for whoever may change or delete it, and is written by whoever may change it. */
const opens = computed(() => props.catalogue.may.update || props.catalogue.may.delete)
const writes = computed(() =>
  props.isNew ? props.catalogue.may.create : props.catalogue.may.update,
)

const name = computed(() => localName(props.feature, locale.value) || t(`${KEY}.untitled`))
const said = computed(() =>
  props.isNew
    ? props.feature.key || t(`${KEY}.newHint`)
    : factLine([
        props.feature.key,
        counted(`${KEY}.held`, props.feature.rooms_count, { zero: true }),
        off.value ? t(`${KEY}.off`) : '',
      ]),
)
</script>

<style scoped>
.feature__mark {
  --tone: var(--ot-brand-500);
}

.feature.is-off .feature__mark {
  --tone: var(--ot-text-faint);
}

.feature.is-off .ot-line__said b {
  color: var(--ot-text-muted);
}

.feature__presses {
  margin-inline-start: auto;
}
</style>
