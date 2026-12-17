import assert from 'node:assert/strict'
import test from 'node:test'
import { queueConstantSelection } from '../../resources/js/admin-constant-selection.js'

const tick = () => new Promise(resolve => setImmediate(resolve))

test('table selection sends both repeated clicks in order and drops disconnected inputs', async () => {
    const owner = {}
    const row = { isConnected: true, closest: () => owner }
    const removed = { isConnected: true, closest: () => owner }
    const calls = []
    let finish
    const wire = {
        $call(name, ...args) {
            calls.push([name, ...args])
            if (calls.length === 1) return new Promise(resolve => { finish = resolve })
        },
    }

    queueConstantSelection(row, wire, 'toggleConstantSelection', ['texts', 'one'])
    queueConstantSelection(removed, wire, 'toggleAllVisibleConstantGroups', [])
    queueConstantSelection(row, wire, 'toggleConstantSelection', ['texts', 'one'])
    removed.isConnected = false
    await tick()
    assert.deepEqual(calls, [['toggleConstantSelection', 'texts', 'one']])

    finish()
    await tick()
    assert.deepEqual(calls, [
        ['toggleConstantSelection', 'texts', 'one'],
        ['toggleConstantSelection', 'texts', 'one'],
    ])
})
