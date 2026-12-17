/**
 * How often each person opens each page in this browser, so the shortcuts on
 * their home screen are the pages they actually use.
 */
const SHELF = 'optitime.page-use.'

export function visitsOf(userId) {
  try {
    return JSON.parse(window.localStorage.getItem(SHELF + userId) || '{}') ?? {}
  } catch {
    return {}
  }
}

export function countVisit(userId, routeName) {
  if (!userId || !routeName) return
  const visits = visitsOf(userId)
  visits[routeName] = (visits[routeName] || 0) + 1
  try {
    window.localStorage.setItem(SHELF + userId, JSON.stringify(visits))
  } catch {
    // Storage refused: the shortcuts keep their usual order.
  }
}
