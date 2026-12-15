import net from 'node:net'

/**
 * The API as the development server asks it (`vite.config.js`), its requests
 * shared out among the servers that answer.
 *
 * PHP's own server answers one request at a time, so `php artisan serve`
 * starts helpers beside it, on the ports from 10,001 above its own
 * (`ServeCommand`). A request goes to whichever has the least to do: a page
 * that asks for five things gets them together, and one slow answer holds up
 * nothing else. A helper is asked once it has been found listening. Without
 * any, or with the API on another machine, everything goes to the one address.
 *
 * An address nobody answers at may be one this machine had on another network
 * (it was written down for a phone, say): then the API is looked for here.
 */

const HERE = '127.0.0.1'
const HELPERS_FROM = 10_001
const HELPERS_AT_MOST = 7
const LOOK_AGAIN_MS = 5000
/** Windows takes two seconds to say that nobody listens on a port. */
const ANSWER_WITHIN_MS = 400

const listens = (port, host = HERE) =>
  new Promise((resolve) => {
    const socket = net.connect({ host, port })
    const say = (answer) => {
      socket.destroy()
      resolve(answer)
    }
    socket.setTimeout(ANSWER_WITHIN_MS, () => say(false))
    socket.once('connect', () => say(true))
    socket.once('error', () => say(false))
  })

/** @param {string} origin the API's own address, e.g. `http://127.0.0.1:8000` */
export function apiServers(origin) {
  const { hostname, port: named } = new URL(origin)
  const port = Number(named) || 80
  let servers = [{ origin, busy: 0 }]
  let target = { target: origin }

  const at = (address) =>
    servers.find((server) => server.origin === address) ?? { origin: address, busy: 0 }

  async function look() {
    const here = hostname === HERE || (!(await listens(port, hostname)) && (await listens(port)))
    if (!here) {
      servers = [at(origin)]
      return
    }
    const found = [at(`http://${HERE}:${port}`)]
    for (let helper = port + HELPERS_FROM; found.length <= HELPERS_AT_MOST; helper += 1) {
      if (!(await listens(helper))) break
      found.push(at(`http://${HERE}:${helper}`))
    }
    servers = found
  }

  return {
    target: origin,
    configure(proxy, options) {
      // The proxy reads these again for every request it passes on.
      target = options
      look()
      setInterval(look, LOOK_AGAIN_MS).unref()
    },
    /** Asked before each request is passed on: here, to say where. */
    bypass(request, response) {
      const server = servers.reduce((least, one) => (one.busy < least.busy ? one : least))
      server.busy += 1
      response.once('close', () => (server.busy -= 1))
      target.target = server.origin
    },
  }
}
