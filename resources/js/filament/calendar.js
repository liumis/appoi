import { Calendar } from '@fullcalendar/core'
import ltLocale from '@fullcalendar/core/locales/lt'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import listPlugin from '@fullcalendar/list'
import timeGridPlugin from '@fullcalendar/timegrid'

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
}

function informedLabel(value) {
    return {
        confirmed: 'Patvirtinta',
        sms_sent: 'Išsiųstas SMS',
        not_answered: 'Nepakėlė',
    }[value] || null
}

function isoDate(date) {
    const pad = (value) => String(value).padStart(2, '0')

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function isNarrowScreen() {
    return window.matchMedia('(max-width: 767px)').matches
}

const calendarViews = {
    diena: 'timeGridDay',
    savaite: 'timeGridWeek',
    menuo: 'dayGridMonth',
    darbotvarke: 'listWeek',
}

window.syncCalendarUrl = function (patch) {
    const url = new URL(window.location.href)

    Object.entries(patch).forEach(([key, value]) => {
        if (value === '' || value === null || value === false) {
            url.searchParams.delete(key)
        } else {
            url.searchParams.set(key, String(value))
        }
    })

    window.history.replaceState(window.history.state, '', url)
}

function calendarToolbar() {
    if (! isNarrowScreen()) {
        return {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
        }
    }

    return {
        left: 'prev,next today',
        center: 'title',
        right: 'timeGridDay,timeGridWeek,listWeek',
    }
}

function followScreenWidth(calendar) {
    const media = window.matchMedia('(max-width: 767px)')

    media.addEventListener('change', () => {
        calendar.setOption('headerToolbar', calendarToolbar())

        if (media.matches && ['timeGridWeek', 'dayGridMonth'].includes(calendar.view?.type)) {
            calendar.changeView('timeGridDay')
        }
    })
}

function informedMark(value) {
    if (! value) {
        return ''
    }

    return `<span class="fc-visit-mark fc-visit-mark-${escapeHtml(value)}"></span>`
}

function arrivedMark(arrived, accepted) {
    if (accepted) {
        return '<span class="fc-visit-arrived is-accepted" title="Priimtas"></span>'
    }

    if (! arrived) {
        return ''
    }

    return '<span class="fc-visit-arrived" title="Atvyko"></span>'
}

function visitTime(event) {
    const format = (date) => date.toLocaleTimeString('lt-LT', { hour: '2-digit', minute: '2-digit', hour12: false })

    if (! event.start) {
        return ''
    }

    return event.end ? `${format(event.start)} – ${format(event.end)}` : format(event.start)
}

function visitTooltipHtml(event) {
    const props = event.extendedProps
    const line = (value, bold = false) => value ? `<div>${bold ? `<strong>${escapeHtml(value)}</strong>` : escapeHtml(value)}</div>` : ''

    return [
        line(visitTime(event)),
        line(event.title),
        line(props.phone),
        line(props.type, true),
        line(props.firstVisit ? 'Pirminis vizitas' : null, true),
        line([props.doctor, props.cabinet].filter(Boolean).join(' · ')),
        line(informedLabel(props.informed)),
        line(props.accepted ? 'Priimtas' : (props.arrived ? 'Atvyko' : null)),
        line(props.storedEnd ? `Įrašyta pabaiga ${props.storedEnd}` : null),
        line(props.comment ? `Komentaras: ${props.comment}` : null),
    ].join('')
}

const visitTooltip = {
    el: null,

    show(event, jsEvent) {
        this.showHtml(visitTooltipHtml(event), jsEvent)
    },

    showHtml(html, jsEvent) {
        if (! this.el) {
            this.el = document.createElement('div')
            this.el.className = 'visit-tooltip'
            document.body.appendChild(this.el)
        }

        this.el.innerHTML = html
        this.el.hidden = false
        this.move(jsEvent)
    },

    move(jsEvent) {
        if (! this.el || this.el.hidden) {
            return
        }

        const gap = 14
        const { offsetWidth: width, offsetHeight: height } = this.el
        const left = Math.min(jsEvent.clientX + gap, window.innerWidth - width - 4)
        const top = jsEvent.clientY + gap + height > window.innerHeight
            ? jsEvent.clientY - height - gap
            : jsEvent.clientY + gap

        this.el.style.left = `${Math.max(4, left)}px`
        this.el.style.top = `${Math.max(4, top)}px`
    },

    hide() {
        if (this.el) {
            this.el.hidden = true
        }
    },
}

window.initVisitCalendar = function (element, wire) {
    if (! element || element.dataset.ready === '1') {
        return
    }

    element.dataset.ready = '1'

    const slotMinutes = Number(element.dataset.slotMinutes) || 15
    const dayEnd = '19:00'

    element.style.setProperty('--visit-day-end', `"${dayEnd}"`)

    const requestedDate = /^\d{4}-\d{2}-\d{2}$/.test(element.dataset.date || '') ? element.dataset.date : undefined

    const calendar = new Calendar(element, {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
        locale: ltLocale,
        initialView: calendarViews[element.dataset.view] || (isNarrowScreen() ? 'timeGridDay' : 'timeGridWeek'),
        initialDate: requestedDate,
        firstDay: 1,
        hiddenDays: [0],
        height: 'auto',
        allDaySlot: false,
        nowIndicator: true,
        longPressDelay: 250,
        slotMinTime: '07:00:00',
        slotMaxTime: `${dayEnd}:00`,
        slotDuration: { minutes: slotMinutes },
        slotLabelInterval: { minutes: slotMinutes },
        slotLabelFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        },
        dayHeaderContent(arg) {
            if (! arg.view.type.startsWith('timeGrid')) {
                return arg.text
            }

            const date = isoDate(arg.date)

            return {
                html: `<span class="fc-day-note"><span>${escapeHtml(arg.text)}</span><button type="button" class="fc-day-note-add" data-date="${date}" title="Pridėti pranešimą">+</button><button type="button" class="fc-day-note-count" data-date="${date}">0</button></span>`,
            }
        },
        eventTimeFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        },
        headerToolbar: calendarToolbar(),
        editable: true,
        eventDurationEditable: true,
        eventStartEditable: true,
        selectable: true,
        selectMirror: true,
        events(info, success, failure) {
            wire.events(info.startStr, info.endStr).then(success).catch(failure)
        },
        eventContent(arg) {
            if (arg.event.extendedProps.schedule) {
                return { html: '' }
            }

            const phone = escapeHtml(arg.event.extendedProps.phone)
            const time = arg.timeText || visitTime(arg.event)
            const informed = arg.event.extendedProps.informed
            const arrived = arg.event.extendedProps.arrived
            const accepted = arg.event.extendedProps.accepted

            return {
                html: `<div class="fc-visit">${informedMark(informed)}${arrivedMark(arrived, accepted)}<div class="fc-visit-time">${escapeHtml(time)}</div><div class="fc-visit-title">${escapeHtml(arg.event.title)}</div>${phone ? `<div class="fc-visit-phone">${phone}</div>` : ''}</div>`,
            }
        },
        eventMouseEnter(info) {
            if (info.event.extendedProps.schedule) {
                return
            }

            visitTooltip.show(info.event, info.jsEvent)
            info.el.onmousemove = (jsEvent) => visitTooltip.move(jsEvent)
        },
        eventMouseLeave() {
            visitTooltip.hide()
        },
        eventWillUnmount() {
            visitTooltip.hide()
        },
        eventDragStart() {
            visitTooltip.hide()
        },
        eventResizeStart() {
            visitTooltip.hide()
        },
        select(info) {
            wire.openCreate(info.startStr, info.endStr)
            calendar.unselect()
        },
        eventClick(info) {
            if (info.event.extendedProps.schedule) {
                return
            }

            visitTooltip.hide()

            if (info.jsEvent.shiftKey && ! info.jsEvent.ctrlKey && ! info.jsEvent.metaKey) {
                info.jsEvent.preventDefault()
                toggleArrived(info)
                return
            }

            if (info.jsEvent.ctrlKey || info.jsEvent.metaKey) {
                info.jsEvent.preventDefault()
                toggleInformed(info)
                return
            }

            wire.openVisit(Number(info.event.id))
        },
        eventDrop(info) {
            saveMove(info)
        },
        eventResize(info) {
            saveMove(info)
        },
    })

    async function toggleInformed(info) {
        const previous = info.event.extendedProps.informed || null

        try {
            const saved = await wire.toggleInformed(info.event.id)
            const next = saved || null

            info.event.setExtendedProp('informed', next)
            replaceMark(info.el, next)        } catch (error) {
            replaceMark(info.el, previous)
        }
    }

    async function toggleArrived(info) {
        const previous = Boolean(info.event.extendedProps.arrived)

        try {
            const saved = await wire.toggleArrived(info.event.id)

            info.event.setExtendedProp('arrived', Boolean(saved))
            replaceArrived(info.el, Boolean(saved))        } catch (error) {
            replaceArrived(info.el, previous)
        }
    }

    function replaceMark(el, informed) {
        el.querySelector('.fc-visit-mark')?.remove()

        if (! informed) {
            return
        }

        el.querySelector('.fc-visit')?.insertAdjacentHTML('afterbegin', informedMark(informed))
    }

    function replaceArrived(el, arrived) {
        el.querySelector('.fc-visit-arrived')?.remove()

        if (! arrived) {
            return
        }

        const visit = el.querySelector('.fc-visit')
        const mark = visit?.querySelector('.fc-visit-mark')

        if (mark) {
            mark.insertAdjacentHTML('afterend', arrivedMark(true))
        } else {
            visit?.insertAdjacentHTML('afterbegin', arrivedMark(true))
        }
    }

    async function saveMove(info) {
        try {
            const saved = await wire.moveVisit(info.event.id, info.event.startStr, info.event.endStr)

            if (! saved) {
                info.revert()
            }
        } catch (error) {
            info.revert()
        }
    }

    calendar.render()
    element.visitCalendar = calendar
    wire.on('calendar-refresh', () => calendar.refetchEvents())

    const minSlotHeight = 18

    const fitHeight = () => {
        const lanes = element.querySelectorAll('.fc-timegrid-slot-lane')

        if (! lanes.length) {
            return
        }

        const available = Math.max(280, window.innerHeight - element.getBoundingClientRect().top - 32)
        const chrome = element.offsetHeight - lanes.length * lanes[0].offsetHeight
        const slot = Math.max(minSlotHeight, Math.floor((available - chrome) / lanes.length))

        element.style.setProperty('--visit-slot-height', `${slot}px`)
        calendar.updateSize()
    }

    let dayNotes = {}

    async function refreshNoteCounts() {
        const badges = [...element.querySelectorAll('.fc-day-note-count')]
        const dates = badges.map((badge) => badge.dataset.date).filter(Boolean)

        if (! dates.length) {
            return
        }

        const days = await wire.noteCounts(dates)

        dayNotes = days

        badges.forEach((badge) => {
            const count = days[badge.dataset.date]?.count ?? 0

            badge.textContent = count
            badge.classList.toggle('has-notes', count > 0)        })
    }

    const dayNotesHtml = (date) => (dayNotes[date]?.notes ?? [])
        .map((note) => `<div class="visit-tooltip-note">${note.author ? `<strong>${escapeHtml(note.author)}</strong><br>` : ''}${escapeHtml(note.message)}</div>`)
        .join('')

    element.addEventListener('mouseover', (event) => {
        const badge = event.target.closest('.fc-day-note-count')
        const html = badge ? dayNotesHtml(badge.dataset.date) : ''

        if (html) {
            visitTooltip.showHtml(html, event)
        }
    })

    element.addEventListener('mousemove', (event) => {
        if (event.target.closest('.fc-day-note-count')) {
            visitTooltip.move(event)
        }
    })

    element.addEventListener('mouseout', (event) => {
        if (event.target.closest('.fc-day-note-count') && ! event.relatedTarget?.closest?.('.fc-day-note-count')) {
            visitTooltip.hide()
        }
    })

    element.addEventListener('click', (event) => {
        const add = event.target.closest('.fc-day-note-add')

        if (add) {
            event.preventDefault()
            event.stopPropagation()
            wire.openNote(add.dataset.date)
            return
        }

        const count = event.target.closest('.fc-day-note-count')

        if (count && Number(count.textContent) > 0) {
            event.preventDefault()
            event.stopPropagation()
            visitTooltip.hide()
            wire.openDayNotes(count.dataset.date)
        }
    })

    fitHeight()
    followScreenWidth(calendar)
    calendar.on('datesSet', (info) => {
        const view = Object.entries(calendarViews).find(([, type]) => type === info.view.type)?.[0] || ''

        window.syncCalendarUrl({
            data: isoDate(info.view.currentStart),
            vaizdas: view,
        })
        fitHeight()
        refreshNoteCounts()
    })
    wire.on('notes-refresh', refreshNoteCounts)
    window.addEventListener('resize', fitHeight)
    refreshNoteCounts()
}

window.initScheduleCalendar = function (element, wire) {
    if (! element || element.dataset.ready === '1') {
        return
    }

    element.dataset.ready = '1'

    const calendar = new Calendar(element, {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
        locale: ltLocale,
        initialView: isNarrowScreen() ? 'timeGridDay' : 'timeGridWeek',
        firstDay: 1,
        hiddenDays: [0],
        height: 640,
        allDaySlot: false,
        nowIndicator: false,
        longPressDelay: 250,
        slotMinTime: '07:00:00',
        slotMaxTime: '20:00:00',
        slotDuration: '00:30:00',
        slotLabelInterval: '00:30:00',
        headerToolbar: calendarToolbar(),
        editable: true,
        eventDurationEditable: true,
        eventResizableFromStart: true,
        eventStartEditable: true,
        selectable: true,
        selectMirror: true,
        displayEventTime: false,
        events(info, success, failure) {
            wire.events(info.startStr, info.endStr).then(success).catch(failure)
        },
        eventContent(arg) {
            return {
                html: `<div class="fc-schedule">${escapeHtml(arg.event.title)}</div>`,
            }
        },
        eventDidMount(info) {
            info.el.removeAttribute('href')
        },
        select(info) {
            wire.createSchedule(info.startStr, info.endStr).then((id) => {
                calendar.unselect()

                if (id) {
                    calendar.refetchEvents()
                }
            }).catch(() => calendar.unselect())
        },
        eventClick(info) {
            info.jsEvent.preventDefault()

            if (info.jsEvent.shiftKey) {
                wire.cloneSchedule(Number(info.event.id)).then(() => calendar.refetchEvents())
                return
            }

            if (info.jsEvent.altKey) {
                wire.confirmDelete(Number(info.event.id))
            }
        },
        eventDrop(info) {
            saveSchedule(info)
        },
        eventResize(info) {
            saveSchedule(info)
        },
    })

    async function saveSchedule(info) {
        try {
            const saved = await wire.moveSchedule(info.event.id, info.event.startStr, info.event.endStr)

            if (! saved) {
                info.revert()
            }
        } catch (error) {
            info.revert()
        }
    }

    calendar.render()
    wire.on('schedule-refresh', () => calendar.refetchEvents())

    let fittedHeight = 0

    const fitHeight = () => {
        const top = element.getBoundingClientRect().top
        const next = Math.max(280, Math.floor(window.innerHeight - top - 32))

        if (next !== fittedHeight) {
            fittedHeight = next
            calendar.setOption('height', next)
        }

        const scroller = element.querySelector('.fc-scrollgrid-section-liquid .fc-scroller')
        const lanes = element.querySelectorAll('.fc-timegrid-slot-lane')

        if (! scroller || ! lanes.length || scroller.clientHeight < 1) {
            return
        }

        let slot = scroller.clientHeight / lanes.length
        element.style.setProperty('--visit-slot-height', `${slot}px`)

        const overflow = scroller.scrollHeight - scroller.clientHeight

        if (overflow > 1) {
            slot -= overflow / lanes.length
            element.style.setProperty('--visit-slot-height', `${Math.max(slot, 8)}px`)
        }
    }

    fitHeight()
    followScreenWidth(calendar)
    calendar.on('datesSet', fitHeight)
    window.addEventListener('resize', fitHeight)
}
