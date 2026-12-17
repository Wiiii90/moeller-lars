const DISPLAY_DURATION_MS = 8000
const EXIT_DURATION_MS = 300
const QUEUE_LIMIT = 8
const SEEN_LIMIT = 48

const shell = document.querySelector('[data-admin-header-notification]')

if (shell) {
    const content = shell.querySelector('[data-admin-header-notification-content]')
    const title = shell.querySelector('[data-admin-header-notification-title]')
    const separator = shell.querySelector('[data-admin-header-notification-separator]')
    const body = shell.querySelector('[data-admin-header-notification-body]')
    const timer = shell.querySelector('[data-admin-header-notification-timer]')
    const counter = shell.querySelector('[data-admin-header-notification-counter]')
    const dismiss = shell.querySelector('[data-admin-header-notification-dismiss]')
    const icons = Array.from(shell.querySelectorAll('[data-admin-header-notification-icon]'))

    let current = null
    let queue = []
    let seen = []
    let expiresAt = null
    let phase = 'idle'
    let revision = 0
    let secondsRemaining = 0
    let lifecycleTimer = null
    let countdownTimer = null

    function cancelLifecycle() {
        if (lifecycleTimer === null) return

        window.clearTimeout(lifecycleTimer)
        lifecycleTimer = null
    }

    function cancelCountdown() {
        if (countdownTimer === null) return

        window.clearTimeout(countdownTimer)
        countdownTimer = null
    }

    function cancelTimers() {
        cancelLifecycle()
        cancelCountdown()
    }

    function render() {
        const visible = current !== null

        shell.hidden = ! visible
        shell.dataset.status = current?.status ?? 'info'
        shell.dataset.phase = phase
        shell.dataset.messageRevision = String(revision)

        if (! visible) {
            content.removeAttribute('title')
            title.textContent = ''
            body.textContent = ''
            body.hidden = true
            separator.hidden = true
            timer.textContent = ''
            counter.textContent = ''
            counter.hidden = true
            dismiss.disabled = true

            for (const icon of icons) icon.hidden = true

            return
        }

        title.textContent = current.title ?? ''

        const bodyText = current.body ?? ''
        body.textContent = bodyText
        body.hidden = bodyText === ''
        separator.hidden = bodyText === ''

        const fullMessage = bodyText === '' ? title.textContent : `${title.textContent}: ${bodyText}`
        if (content.title !== fullMessage) content.title = fullMessage

        timer.textContent = `${secondsRemaining}s`

        dismiss.disabled = phase === 'leaving'

        const pendingCount = queue.length
        counter.textContent = pendingCount > 0 ? `+${pendingCount}` : ''
        counter.hidden = pendingCount === 0

        const status = ['success', 'warning', 'danger'].includes(current.status)
            ? current.status
            : 'info'

        for (const icon of icons) {
            icon.hidden = icon.dataset.adminHeaderNotificationIcon !== status
        }
    }

    function updateCountdown() {
        cancelCountdown()

        if (current === null || expiresAt === null) {
            secondsRemaining = 0
            render()
            return
        }

        const remainingMs = Math.max(0, expiresAt - Date.now())
        const nextSeconds = Math.ceil(remainingMs / 1000)
        if (nextSeconds !== secondsRemaining) {
            secondsRemaining = nextSeconds
            timer.textContent = `${secondsRemaining}s`
        }

        if (remainingMs <= 0) return

        countdownTimer = window.setTimeout(
            updateCountdown,
            Math.min(250, remainingMs),
        )
    }

    function finishCurrent(expectedId) {
        if (current !== null && String(current.id ?? '') !== expectedId) return

        current = null
        expiresAt = null
        phase = 'idle'
        secondsRemaining = 0
        cancelTimers()
        render()

        if (queue.length > 0) {
            lifecycleTimer = window.setTimeout(promoteNext, 0)
        }
    }

    function beginLeave(expectedId) {
        if (current === null || String(current.id ?? '') !== expectedId) return

        cancelCountdown()
        cancelLifecycle()
        secondsRemaining = 0
        phase = 'leaving'
        render()

        lifecycleTimer = window.setTimeout(
            () => finishCurrent(expectedId),
            EXIT_DURATION_MS,
        )
    }

    function armLifecycle() {
        cancelLifecycle()

        if (current === null || expiresAt === null) return

        const currentId = String(current.id ?? '')
        const remainingMs = expiresAt - Date.now()

        if (remainingMs <= 0) {
            beginLeave(currentId)
            return
        }

        lifecycleTimer = window.setTimeout(
            () => beginLeave(currentId),
            remainingMs,
        )
    }

    function startNotification(notification) {
        current = notification
        expiresAt = Date.now() + DISPLAY_DURATION_MS
        secondsRemaining = Math.ceil(DISPLAY_DURATION_MS / 1000)
        revision += 1
        phase = 'entering'

        render()
        armLifecycle()
        updateCountdown()
    }

    function promoteNext() {
        lifecycleTimer = null

        const next = queue.shift() ?? null
        if (next === null) {
            render()
            return
        }

        startNotification(next)
    }

    function accept(notification) {
        if (! notification || typeof notification !== 'object') return

        const id = String(notification.id ?? '')
        if (id !== '' && seen.includes(id)) return

        if (id !== '') {
            seen.push(id)
            if (seen.length > SEEN_LIMIT) {
                seen = seen.slice(-SEEN_LIMIT)
            }
        }

        const normalized = {
            id,
            title: String(notification.title ?? ''),
            body: notification.body === null || notification.body === undefined
                ? ''
                : String(notification.body),
            status: String(notification.status ?? 'info'),
        }

        if (current === null) {
            startNotification(normalized)
            return
        }

        if (queue.length >= QUEUE_LIMIT) {
            queue.shift()
        }

        queue.push(normalized)
        render()
    }

    dismiss.addEventListener('click', () => {
        if (current === null || phase === 'leaving') return

        // Dismiss only the active presentation. The durable mailbox is untouched.
        // The existing leave lifecycle advances the bounded queue in FIFO order.
        beginLeave(String(current.id ?? ''))
    })

    window.addEventListener('admin-header-notification', (event) => {
        accept(event.detail?.notification ?? event.detail)
    })

    const initial = shell.querySelector('[data-admin-header-notification-initial]')
    if (initial) {
        try {
            const notifications = JSON.parse(initial.textContent || '[]')
            if (Array.isArray(notifications)) {
                notifications.forEach(accept)
            }
        } catch (error) {
            console.error('Invalid initial admin Notification payload.', error)
        }

        initial.remove()
    }
}
