# OptiTime: the interface

The web app: Vue 3 and Vite, in Arabic (right to left) and English. How to set
it up is in the [project's README](../README.md#getting-it-running).

## Where things are

| Folder                     | What it holds                                                                                                                                                            |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `src/features/`            | One folder for each part of the work, with its `api` (the server's addresses), `lib` (plain functions), `model` (stores and composables) and `ui` (pages and components) |
| `src/api/`                 | How the server is asked: `useFresh` for one address, `useList` for a list by pages, `useReading` and `useShelf` for everything else                                      |
| `src/app/router/routes.js` | Every page, its address and the permission it asks for                                                                                                                   |
| `src/app/plugins/`         | What works on every page by itself: the menus of every `<select>`, the date pickers, the document's title                                                                |
| `src/assets/`              | The design: `tokens.css` (colours, sizes, motion) and `ui/` (one file for each part, as `ot-*` classes)                                                                  |
| `src/components/`          | What every page shares: the frame, dialogs, side panels                                                                                                                  |
| `src/lib/`                 | Small shared functions: `names` (people's and places' names), `formats` (numbers and dates), `clock` (times and dates as the server writes them), `usePanelFocus`        |
| `src/i18n/locales/`        | The words, the same keys in both languages                                                                                                                               |

## Conventions

- A page shows what it was last told, then asks whether anything is new. Read
  through `src/api/`, not with a request in `onMounted`.
- Colours, sizes and durations come from `tokens.css`. What another page needs
  too goes to `src/assets/ui/`.
- Every `<select>` and date field stays the browser's own; the system's menu
  and picker open from it.
- A new text gets a key in both languages.

## While working

```bash
npm run dev
npm run lint
npm run build
npm run site      # the built site on port 4173, to show it or try it on a phone
```
