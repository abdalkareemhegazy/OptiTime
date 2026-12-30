<template>
  <div class="ot-page">
    <PlacesHead @catalogue="catalogue = true" @create="create" />

    <div class="ot-register">
      <FolderTabs
        :chosen="shown.side"
        :label="t(`${KEY}.sides.label`)"
        :tabs="folders"
        @pick="turnTo"
      />
      <section class="ot-paper" :aria-label="t(`${KEY}.sides.${shown.side}`)">
        <RegisterBar
          v-model:q="shown.q"
          v-model:sort="shown.sort"
          :chips="chips"
          :facets="facets"
          :placeholder="t(`${KEY}.search.${about}`)"
          :shown="counted(`${KEY}.shown.${about}`, visible.length)"
          :sorts="sorts"
          @clear="clear"
          @pick="pick"
          @remove="shown[$event] = ''"
        />
        <PlacesList />
      </section>
    </div>
  </div>

  <PlaceDetails :view="openView" />
  <PlaceFile :editor="editor" />
  <PlaceDeleteDialog />
  <FeatureCatalogue v-model:open="catalogue" />
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import {
  providePlacesDesk,
  usePlaceActions,
} from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaceEditor } from '@/features/rooms/model/composables/usePlaceEditor'
import { usePlacesBar } from '@/features/rooms/model/composables/usePlacesBar'
import { usePlacesRegister } from '@/features/rooms/model/composables/usePlacesRegister'
import FeatureCatalogue from '@/features/rooms/ui/components/catalogue/FeatureCatalogue.vue'
import PlaceDetails from '@/features/rooms/ui/components/details/PlaceDetails.vue'
import PlaceFile from '@/features/rooms/ui/components/file/PlaceFile.vue'
import PlaceDeleteDialog from '@/features/rooms/ui/components/PlaceDeleteDialog.vue'
import PlacesHead from '@/features/rooms/ui/components/register/PlacesHead.vue'
import PlacesList from '@/features/rooms/ui/components/register/PlacesList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The campuses, the buildings on them and the rooms in them, on one page.
 * The head answers whether every room the timetable may use is fit for it
 * and the largest section has somewhere to go. All of it is drawn first, and
 * drawn on: added to, changed, moved and deleted where it stands; then the
 * rooms are listed under their buildings, and the buildings under their
 * campuses. Any of them opens its details beside it, and the features a room
 * may offer are kept from the head.
 */
const KEY = 'pages.roomsManagement'

const { t } = useI18n()
const counted = useCounted()

const register = usePlacesRegister()
const { shown, about, visible, openView, clear, pick, turnTo } = register
const { folders, sorts, facets, chips } = usePlacesBar(register)

const editor = usePlaceEditor(register)
providePlacesDesk({ ...usePlaceActions(register), editor })

/** From the head: a room is already in the building the drawing has gone into. */
const create = (kind) =>
  editor.openCreate(kind, kind === 'room' && shown.at ? { building_id: shown.at } : {})

const catalogue = ref(false)
</script>
