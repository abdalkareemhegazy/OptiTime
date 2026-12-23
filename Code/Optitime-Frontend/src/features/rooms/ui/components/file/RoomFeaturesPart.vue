<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.features`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.featuresHint`) }}</p>
      </header>
      <p v-if="editor.errors.features" class="ot-note is-danger" role="alert">
        <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ editor.errors.features }}
      </p>
      <p v-if="!offered.length" class="ot-note">
        <i class="bi bi-stars" aria-hidden="true"></i>{{ t(`${KEY}.noFeatures`) }}
      </p>
      <ul v-else class="offer">
        <li
          v-for="feature in offered"
          :key="feature.id"
          class="offer__one"
          :class="{ 'is-held': held(feature) }"
        >
          <label class="ot-switch">
            <AppToggleSwitch
              :model-value="Boolean(held(feature))"
              @update:model-value="editor.toggleFeature(feature.id)"
            />
            <span>
              <b
                ><i :class="feature.icon || 'bi bi-stars'" aria-hidden="true"></i>
                {{ localName(feature) }}</b
              >
              <small v-if="!feature.is_active">{{ t(`${KEY}.featureOff`) }}</small>
            </span>
          </label>
          <AppTextField
            v-if="held(feature)"
            class="offer__count"
            :aria-label="t(`${KEY}.quantityOf`, { name: localName(feature) })"
            ltr
            :maxlength="4"
            :model-value="String(held(feature).quantity)"
            type="number"
            @update:model-value="editor.setQuantity(feature.id, $event)"
          />
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { localName } from '@/lib/names'

/**
 * What a room offers, each with how many: the catalogue's features, a
 * switch each; one switched off in the catalogue stays only where it is held.
 */
const KEY = 'pages.roomsManagement.file'

const props = defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
const { features } = usePlaces()

const held = (feature) => props.editor.draft.features.find((one) => one.feature_id === feature.id)
const offered = computed(() =>
  features.value.filter((feature) => feature.is_active || held(feature)),
)
</script>

<style scoped>
.offer {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.offer__one {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ot-s-3);
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  transition: background var(--ot-d-fast) var(--ot-ease-out);
}

.offer__one.is-held {
  background: var(--ot-surface-2);
}

.offer__one b i {
  color: var(--ot-brand-500);
}

.offer__count {
  inline-size: 6rem;
}
</style>
