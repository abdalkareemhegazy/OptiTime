import { storeToRefs } from 'pinia'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useOwnEquipment } from '@/features/equipment/model/composables/useOwnEquipment'
import { useSidebarNavigation } from '@/features/navigation/model/composables/useSidebarNavigation'
import { useAuthStore } from '@/store/auth.store'
import { useUiStore } from '@/store/ui.store'

/** Below this the rail becomes a drawer. */
const PHONE = 992

/** Who is signed in, what they may open, and how the rail stands. */
export function useShell() {
  const router = useRouter()
  const authStore = useAuthStore()
  const uiStore = useUiStore()

  const { user, roleColor } = storeToRefs(authStore)
  useOwnEquipment()
  const { roleKey, visibleSections } = useSidebarNavigation()

  // Persisted in the UI store, so it survives a reload.
  const isCollapsed = computed(() => uiStore.isSidebarCollapsed)
  const isMobile = ref(window.innerWidth <= PHONE)
  const isDrawerOpen = ref(false)
  const userInitial = computed(() => user.value?.name?.trim()?.charAt(0) || '?')
  const userAvatar = computed(() => user.value?.avatar_url ?? '')

  function measure() {
    isMobile.value = window.innerWidth <= PHONE
  }

  watch(isMobile, (mobile) => {
    if (!mobile) isDrawerOpen.value = false
  })

  onMounted(() => window.addEventListener('resize', measure))
  onBeforeUnmount(() => window.removeEventListener('resize', measure))

  /** One control, two meanings: collapse on a desktop, the drawer on a phone. */
  function toggleSidebar() {
    if (isMobile.value) isDrawerOpen.value = !isDrawerOpen.value
    else uiStore.toggleSidebar()
  }

  function closeDrawer() {
    isDrawerOpen.value = false
  }

  async function logout() {
    closeDrawer()
    await authStore.logout()
    router.push('/login')
  }

  return {
    user,
    roleColor,
    roleKey,
    visibleSections,
    userInitial,
    userAvatar,
    isCollapsed,
    isMobile,
    isDrawerOpen,
    toggleSidebar,
    closeDrawer,
    logout,
  }
}
