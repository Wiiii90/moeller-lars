const pendingByWorkspace = new WeakMap()

// Livewire coalesces identical calls sent together. A repeated toggle is a
// separate intent, so let each one settle before sending the next.
export function queueTableSelection(input, wire, method, args) {
    const workspace = input.closest('[data-admin-table-selection-workspace]')
    if (!workspace) return
    const previous = pendingByWorkspace.get(workspace) ?? Promise.resolve()
    const pending = previous.then(() => {
        if (input.isConnected) return wire.$call(method, ...args)
    })
    const settled = pending.catch(() => {})
    pendingByWorkspace.set(workspace, settled)
    settled.then(() => {
        if (pendingByWorkspace.get(workspace) === settled) pendingByWorkspace.delete(workspace)
    })
}
