/** What scrolls under a page: the shell's page, never the window; the one around `from` where there is one. */
export const pageScroller = (from = null) =>
  from?.closest?.('.shell__page') ??
  document.querySelector('.shell__page') ??
  document.scrollingElement
