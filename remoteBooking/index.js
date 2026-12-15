// 20261006 CL/LH SST-842: stop with a message when vibrantPaymentLink.php returns an error instead of a link.
// 20261015 CL/LH SST-842: reject the booking (deletes the order and rentalperiod) when no payment link is returned.
// 20261105 CL/LH createBooking's refusal (409: the period is no longer free, 400: no booking) is shown, and no payment link is asked for.
// 20261105 CL/LH After the payment the page says the confirmation was mailed only when sendMail.php answers sent: true.
// 20261111 CL/MMR SST-995: the calendar shows without closed days, and closed days are blocked (map returned nothing).
//                 A start date whose rental would end on a closed day is refused with a message (no onChange loop).
// 20261111 CL/MMR SST-992: also read the account from ?id=, the form older «Ekstern booking» links use.
// 20261111 CL/MMR SST-992 (review): the account comes from index.php (validated), not from the link, and is URL-encoded where it is used.
// 20261111 CL/MMR SST-998: dates shown and used to pick the free unit are the local day (toISOString() gave the UTC day before).
// 20261116 CL/ASR createCust, createBooking and updateBooking go with the session cookie (credentials "same-origin"): api.php approves or rejects only a booking this browser's session made.
//                 An approval that api.php refuses or cannot invoice shows that the booking was not confirmed, with its number, and sends no confirmation mail; a refused rejection says so.
//                 The payment status is asked for one request at a time, so the booking is approved or rejected once.
//                 updateBooking counts as done only an answer in JSON with the status it asked for (approved, or deleted for a rejection or a timeout), so a page PHP printed with HTTP 200 instead (an alert from the invoicing) is not taken for a confirmed booking.
// 20261210 CL/MMR SST-998 (Codex r4): a unit counts as booked by calendar days (the reservation's in Danish time, as api.php checks them), so a browser in another time zone no longer offers a unit whose rental starts on the last day.
//                 The calendar checks each start day for the period the page books (days for the unit «dag», weeks otherwise), not always weeks of 7 days.
//                 calendarView is indented consistently (whitespace only).
//                 The days are read in the time zone api.php sends with getAllDates (X-Booking-Timezone), and a start day without a free unit is refused with a message instead of an error.
//                 The start day's free unit is looked up before createCust; when createCust gives no customer, or a field is empty, the page says so and the button can be used again.
// 20261215 CL/MMR SST-998 (review): closed days are read in the time zone from getAllDates (bookingDay with bookingDays), so the calendar blocks the same day api.php treats as closed.

// SST-998: a Date as the local calendar day YYYY-MM-DD; toISOString() gives the UTC day, which is the day before at local midnight.
const localDay = d => d.getFullYear() + "-" + ("0" + (d.getMonth() + 1)).slice(-2) + "-" + ("0" + d.getDate()).slice(-2)
// SST-998: the days of the booking calendar are those of the time zone api.php reads and checks them in, which getAllDates sends
// as X-Booking-Timezone; Europe/Copenhagen (Saldi's default) when the header is missing or names no time zone.
const bookingDayFormat = timeZone => {
    const options = {year: "numeric", month: "2-digit", day: "2-digit"}
    try {
        return new Intl.DateTimeFormat("en-CA", Object.assign({timeZone: timeZone || "Europe/Copenhagen"}, options))
    } catch (e) {
        return new Intl.DateTimeFormat("en-CA", Object.assign({timeZone: "Europe/Copenhagen"}, options))
    }
}
// SST-998: a unix time from api.php as its day YYYY-MM-DD in the booking calendar (format from bookingDayFormat), so a browser in
// another time zone sees the same days; no time (null) gives 1970-01-01, as (int) does in api.php.
const bookingDay = (t, format) => {
    const parts = {}
    format.formatToParts(new Date(Number(t) * 1000)).forEach(part => {
        parts[part.type] = part.value
    })
    return parts.year + "-" + parts.month + "-" + parts.day
}

// updateBooking answers {"status": ...} when it did what it was asked, and {"error": ...} otherwise: 403 for a booking
// this browser's session did not make, 409 for an invoiced order (not rejected) or a booking without an order, 500 when
// the order could not be invoiced.
// The call is done only when the answer is that JSON with the status it asks for: approved for an approval, deleted for
// a rejection or a timeout. An alert levering() or batch_salg() printed before it stopped comes with HTTP 200, and is not.
const updateBooking = async (db, bookingId, status) => {
    const res = await fetch(`api.php?updateBooking&id=${encodeURIComponent(db)}`, {
        method: "POST",
        credentials: "same-origin",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            "id": bookingId,
            "status": status
        })
    }).catch(() => null)
    const json = res ? await res.json().catch(() => null) : null
    const answer = json !== null && typeof json === "object" ? json : {} // a page PHP printed instead of JSON is no answer
    const done = status === "approved" ? "approved" : "deleted" // what api.php answers when it did what was asked
    return {"ok": res !== null && res.ok && answer.status === done, "status": res ? res.status : 0, "answer": answer}
}

const productsView = async (main, db) => {
    const products = await fetch(`api.php?getAllProducts&id=${encodeURIComponent(db)}`,{
        method: "GET",
        headers: {
            "Content-Type": "application/json"
        }
    }).then(response => {
        return response.json()
    })

    const div = document.createElement('div')
    div.classList.add("grid", "grid-cols-1", "gap-2", "sm:grid-cols-1", "md:grid-cols-3")
    main.appendChild(div)
    products.forEach(product => {
    div.innerHTML += `<div class="product-container flex flex-wrap justify-between products" id="${product.product_id}">
                        <div id="${product.product_id}" class="product-card flex flex-col items-center rounded-lg shadow md:flex-row border-gray-700 bg-gray-800 hover:bg-gray-700 cursor-pointer basis-1/3 flex-grow m-2">
                            <img id="${product.product_id}" class="object-cover w-full rounded-t-lg h-96 md:h-auto md:w-1/3 md:rounded-none md:rounded-s-lg images" src="../bilag/${encodeURIComponent(db)}/varefotos/${encodeURIComponent(product.product_id)}" alt="">
                            <div id="${product.product_id}" class="flex flex-col justify-between w-full p-4 leading-normal">
                                <h5 id="${product.product_id}" class="mb-2 text-2xl font-bold tracking-tight text-white md:text-md">${product.product_name}</h5>
                                <p id="${product.product_id}" class="mb-3 font-normal text-gray-400">${product.descript != null ? product.descript : ""}</p>
                                <button id=${product.product_id} class="text-2xl lg:text-sm bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded w-32 lg:w-20">Vælg</button>
                            </div>
                        </div>
                    </div>`
    })

    document.querySelectorAll('.images').forEach((item) => {
        item.onerror = function(){
            item.classList.add("hidden")
        }
    })

    return {"products": products, "div": div}
}

const priceView = async (main, product, price) => {
    const div = document.createElement('div')
    main.appendChild(div)
    let unit
    if(product.unit.toLowerCase() === "dag"){
        unit = "dage"
    }else{
        unit = "uger"
    }
    // make price danish format with comma instead of dot
    price = price.toString().replace(".", ",")
    div.innerHTML += `<div class="lg:py-32">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
  <button class="mt-10 w-24 block w-full rounded-md bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 prev">Tilbage</button>
    <div class="mx-auto mt-20 lg:mt-16 max-w-2xl rounded-3xl ring-1 ring-gray-200 lg:mx-0 lg:flex lg:max-w-none border-gray-700 bg-gray-800">
      <div class="p-8 sm:p-10 lg:flex-auto text-white">
        <h3 class="text-2xl font-bold tracking-tight">${product.product_name}</h3>
        <p class="mt-6 text-xl lg:text-base leading-7">${(product.descript != null) ? product.descript : ""}</p>
        <div class="mt-10 flex items-center gap-x-4">
          <h4 class="flex-none text-2xl lg:text-sm font-semibold leading-6">Vælg ${unit}</h4>
          <div class="h-px flex-auto bg-gray-100"></div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-2 md:grid-cols-4 gap-2 mt-4 units">
        </div>
      </div>
      <div class="-mt-2 p-2 lg:mt-0 lg:w-full lg:max-w-md lg:flex-shrink-0">
        <div class="rounded-2xl h-full bg-gray-50 py-10 text-center ring-1 ring-inset ring-gray-900/5 lg:flex lg:flex-col lg:justify-center lg:py-16">
          <div class="mx-auto max-w-xs px-8">
            <p class="text-2xl lg:text-base font-semibold text-gray-600 week-price">${product.periods[0].amount} ${(product.periods[0].amount == 1) ? unit.substring(0, 3) : unit}</p>
            <p class="mt-6 flex items-baseline justify-center gap-x-2">
              <span class="text-5xl font-bold tracking-tight text-gray-900 price">${price}</span>
              <span class="text-xl lg:text-sm font-semibold leading-6 tracking-wide text-gray-600">DKK</span>
            </p>
            <button class="mt-2 lg:mt-0 block w-full rounded-md bg-indigo-600 px-3 py-2 text-center text-xl lg:text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 next">Vælg periode</button>
            <p class="mt-6 text-xl lg:text-xs leading-5 text-gray-600">Du betaler først efter at have valgt hvilken periode du ønsker at booke standen</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>`
    const units = document.querySelector('.units')
    product.periods.forEach(period => {
        if(period.amount == 1){
            units.innerHTML += `<button class="text-xl lg:text-sm bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded weeks" id="${period.amount}">${period.amount} ${unit.substring(0, 3)}</button>`
        }else{
            units.innerHTML += `<button class="text-xl lg:text-sm bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded weeks" id="${period.amount}">${period.amount} ${unit}</button>`
        }
    })
    if(product.choose_periods == 1){
        units.innerHTML += '<button class="bg-blue-500 hover:bg-blue-700 text-white text-xl lg:text-sm font-bold py-2 px-4 rounded weeks choose" id="0">Vælg periode</button>'
        choose = document.querySelector('.choose')
        choose.addEventListener('click', (e) => {
            e.preventDefault()
            weeks = prompt(`Indtast antal ${unit} ${(product.max != 0 || product.max != null) ? "(max " + product.max + ")" : "" }`, 1)
            if(weeks > 0 || !isNaN(weeks)){
                weeks = parseInt(weeks)
                if(weeks > product.max && product.max != 0){
                    weeks = product.max
                    alert(`Du kan maksimalt booke ${product.max} ${unit}`)
                }
                choose.id = weeks
            }else{
                alert("Du skal skrive et gyldigt nummer")
                weeks = 1
                choose.id = weeks
            }
        })
    }
    return {"div": div}
}

const calendarView = async (main, product, weeks, price, db) => {
    // SST-998: the last day of a rental from start, as the page books it: weeks days for the unit «dag», weeks of 7 days otherwise
    const periodEnd = start => {
        const end = new Date(start)
        end.setDate(start.getDate() + (product.unit.toLowerCase() === "dag" ? parseInt(weeks) : weeks*7))
        return end
    }

    const bookingsResponse = await fetch(`api.php?getAllDates=${product.product_id}&id=${encodeURIComponent(db)}`,{
        method: "GET",
        headers: {
            "Content-Type": "application/json"
        }
    })
    const bookings = await bookingsResponse.json()
    // SST-998: the reservations' days in api.php's time zone, as createBooking checks them
    const bookingDays = bookingDayFormat(bookingsResponse.headers.get("X-Booking-Timezone"))
    console.log(bookings)

    const div = document.createElement('div')
    main.appendChild(div)
    div.innerHTML += `<div class="lg:py-32">
        <div class="mx-auto max-w-7xl px-6 lg:px-8">
        <button class="mt-10 w-24 block w-full rounded-md bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 prev">Tilbage</button>
            <div class="mx-auto mt-16 lg:mt-20 max-w-2xl rounded-3xl ring-1 ring-gray-200 lg:mx-0 lg:flex lg:max-w-none border-gray-700 bg-gray-800">
                    <div class="p-5 [&>*]:mx-auto">
                            <div id="calendar"></div>
                    </div>
                    <div class="p-8 sm:p-10 lg:flex-auto text-white">
                    <h3 class="text-2xl font-bold tracking-tight">${product.product_name}</h3>
                    <p class="mt-6 text-base leading-7">${(product.descript != null) ? product.descript : ""}</p>
                    <div class="grid grid-cols-2">
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">Fra:</p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1 from"></p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">Til:</p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1 to"></p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">Uger:</p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">${weeks}</p>
                        <div class="flex items-center gap-x-4 col-span-2 mt-4">
                            <div class="h-px flex-auto bg-gray-100"></div>
                        </div>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">Pris:</p>
                        <p class="mt-3 text-xl lg:text-base leading-7 col-span-1">${price} kr.</p>
                    </div>
                    <div class="flex justify-end mt-2 lg:mt-0">
                            <button class="block rounded-md bg-indigo-600 px-3 py-2 text-center text-xl lg:text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 w-32 lg:w-24 rental">lej stand</button>
                    </div>
                    </div>
            </div>
        </div>
    </div>`

    document.body.addEventListener('click', function(event) {

        if (event.target.matches('[data-modal-toggle]')) {
            const selectedDates = datePick.selectedDates
            if(selectedDates.length > 0){
                let modalId = event.target.getAttribute('data-modal-target')
                if(modalId == "" || modalId == null || modalId == undefined){
                    modalId = event.target.getAttribute('data-modal-toggle')
                }
                const modal = document.getElementById(modalId)
                if (modal) {
                    if (modal.classList.contains('hidden')) {
                        modal.classList.remove('hidden')
                    } else {
                        modal.classList.add('hidden')
                    }
                    modal.setAttribute('aria-hidden', 'false')
                } else {
                    console.error('No modal found with ID:', modalId)
                }
            }else{
                alert("Du skal vælge en dato")
            }
        }
    })

    // Object to store available dates by ID
    let availableDatesById = []

    // get closed dates
    const getClosedDates = await fetch(`api.php?getClosedDates&id=${encodeURIComponent(db)}`,{
        method: "GET",
        headers: {
            "Content-Type": "application/json"
        }
    }).then(response => {
        return response.json()
    })

    // SST-995: without closed days the API answers {"success":false,...}, so only a list holds dates;
    // the formatted date must be returned, or flatpickr gets a list of undefined and blocks nothing.
    // SST-998: a closed day is read in the booking calendar's time zone (bookingDays), as the bookings are.
    const closedDates = Array.isArray(getClosedDates) ? getClosedDates.map(entry => bookingDay(entry.date, bookingDays)) : []

    const datePick = flatpickr("#calendar", {
        inline: true, // This makes the calendar always visible
        mode: "range",
        dateFormat: 'Y-m-d',
        minDate: 'today',
        theme: "dark",
        locale: "da",
        disable: closedDates,
        onDayCreate: (dObj, dStr, fp, dayElem) => {
            const date = dayElem.dateObj
            const endDate = periodEnd(date) // SST-998: the period the page books, so a free «dag» rental is not refused
        
            const allItemIds = [...new Set(bookings.map(b => b.id))] // Get unique item IDs
            console.log(allItemIds)
            const isDateAvailable = allItemIds.some(itemId => {
                // Check if this specific item is reserved during the period
                const isItemReserved = bookings.some(res => {
                    if (res.id !== itemId) return false
                    
                    // SST-998: compare calendar days, as api.php does (rental_period_taken()): the cell's days as shown,
                    // the reservation's days in the booking calendar, whatever the browser's time zone
                    return bookingDay(res.rt_from, bookingDays) <= localDay(endDate) && bookingDay(res.rt_to, bookingDays) >= localDay(date)
                })
                // Add this available date to our tracking array
                if (!isItemReserved) {
                    availableDatesById.push([itemId, localDay(date)])
                }
                // If item is not reserved, it's available
                return !isItemReserved
            })
        
            if (!isDateAvailable) {
                dayElem.classList.add("disabled")
            }
        },
        onChange: async (selectedDates, dateStr, instance) => {
            let startDate, endDate

            // Check if two dates are selected (start and end of the range)
            if (selectedDates.length === 2) {
                startDate = selectedDates[0]
                endDate = selectedDates[1]
            } else if (selectedDates.length === 1) {
                startDate = selectedDates[0]
                endDate = periodEnd(startDate)

                // SST-995: an end date on a closed day is not allowed. flatpickr drops a disabled date from
                // setDate, which calls onChange again with one date and loops, so stop here instead.
                const endDay = endDate.getFullYear() + "-" + ("0" + (endDate.getMonth() + 1)).slice(-2) + "-" + ("0" + endDate.getDate()).slice(-2)
                if (closedDates.includes(endDay)) {
                    instance.clear(false)
                    document.querySelector('.from').innerHTML = ''
                    document.querySelector('.to').innerHTML = ''
                    alert("Slutdatoen " + endDay + " er en lukkedag. Vælg en anden startdato.")
                    return
                }

                // Update the calendar selection to the new range
                instance.setDate([startDate, endDate], true)
            }

            // Format startDate and endDate to YYYY-MM-DD
            startDate = localDay(startDate)
            if (endDate) endDate = localDay(endDate)
            document.querySelector('.from').innerHTML = `${startDate}`
            document.querySelector('.to').innerHTML = `${endDate}`
        }
    })

    const rental = document.querySelector('.rental')
    rental.addEventListener('click', (e) => {
        const selectedDates = datePick.selectedDates
        let startDate, endDate
        if (selectedDates.length === 2) {
            startDate = selectedDates[0]
            endDate = selectedDates[1]
        } else if (selectedDates.length === 1) {
            startDate = selectedDates[0]
            endDate = periodEnd(startDate)
        }else{
            console.error("No dates selected")
            alert("Du skal vælge en dato")
            return
        }
        const modal = document.getElementById('crud-modal')
        if (modal) {
            if (modal.classList.contains('hidden')) {
                modal.classList.remove('hidden')
            } else {
                modal.classList.add('hidden')
            }
            modal.setAttribute('aria-hidden', 'false')
        } else {
            console.error('No modal found with ID: crud-modal')
        }
    })

    const paymentButtons = document.querySelectorAll('.payment')
    paymentButtons.forEach(button => {
        button.addEventListener('click', async (e) => {
            e.preventDefault()

            // close modal
            const modal = document.getElementById('crud-modal')
            if (modal) {
                modal.classList.add('hidden')
                modal.setAttribute('aria-hidden', 'true')
            } else {
                console.error('No modal found with ID: crud-modal')
            }

            const selectedDates = datePick.selectedDates
            let startDate, endDate

            if (selectedDates.length === 2) {
                button.disabled = true
                startDate = selectedDates[0]
                endDate = selectedDates[1]
            } else if (selectedDates.length === 1) {
                button.disabled = true
                startDate = selectedDates[0]
                endDate = periodEnd(startDate)
            }else{
                console.error("No dates selected")
                alert("Du skal vælge en dato")
                return
            }

            const name = document.querySelector('input[name=name]').value
            const email = document.querySelector('input[name=email]').value
            const tlf = document.querySelector('input[name=tlf]').value
            const addr = document.querySelector('input[name=addr]').value
            const zip = document.querySelector('input[name=zip]').value
            const city = document.querySelector('input[name=city]').value

            if(name === "" || email === "" || tlf === "" || addr === "" || zip === "" || city === ""){
                button.disabled = false // SST-998: the customer fills in the field and sends again
                alert("Udfyld venligst alle felter")
                return
            }

            let offset = startDate.getTimezoneOffset()
            let localDate = new Date(startDate.getTime() - offset * 60 * 1000)
            startDate = localDate.toISOString().split('T')[0]

            offset = endDate.getTimezoneOffset()
            localDate = new Date(endDate.getTime() - offset * 60 * 1000)
            endDate = localDate.toISOString().split('T')[0]

            const shuffleArray = array => {
                for (let i = array.length - 1; i > 0; i--) {
                    const j = Math.floor(Math.random() * (i + 1));
                    // Store temporarily to avoid TDZ issues
                    const temp = array[i];
                    array[i] = array[j];
                    array[j] = temp;
                }
                return array;
            }
            // get id from availableDatesById based on startDate
            const shuffledArray = shuffleArray(availableDatesById)
            const available = shuffledArray.find(([id, date]) => date === startDate)
            // SST-998: no free unit from that day (the day is shown as unavailable): book nothing, say so, and let the customer pick again.
            // Checked before createCust, so a day without a free unit does not depend on the customer service.
            if (!available) {
                button.disabled = false
                alert("Der er ingen ledig stand i den valgte periode. Vælg en anden dato.")
                return
            }
            const id = available[0]

            let data = {
                "name": name,
                "email": email,
                "tlf": tlf,
                "addr": addr,
                "zip": zip,
                "city": city
            }

            const res = await fetch(`api.php?createCust&id=${encodeURIComponent(db)}`,{
                method: "POST",
                credentials: "same-origin", // the customer's handle is kept in this session
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify(data)
            }).then(response => {
                return response.json()
            }).catch(() => null) // no answer, or a page PHP printed instead of JSON
            // SST-998: without the customer's handle there is no booking: say so and let the customer try again
            if (!res || !res.id) {
                button.disabled = false
                alert("Bookingen kunne ikke oprettes. Prøv igen, eller kontakt udlejeren.")
                return
            }

            const custId = res.id
            data = {
                "product_id": product.id,
                "start_date": startDate,
                "end_date": endDate,
                "weeks": weeks,
                "price": price * 0.8,
                "item_id": id,
                "cust_id": custId,
                "sku": product.sku,
                "unit": product.unit,
            }

            const booking = await fetch(`api.php?createBooking&id=${encodeURIComponent(db)}`,{
                method: "POST",
                credentials: "same-origin", // the session holds the customer's handle and gets the booking
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify(data)
            })
            const response = await booking.json().catch(() => ({}))
            // api.php refuses a stand booked or blocked since the calendar was drawn (409), and a booking it cannot make (400).
            // Then there is no hold to pay for: say so and stop before the payment link.
            if (!booking.ok || !response.id) {
                alert(booking.status === 409
                    ? "Den valgte periode er ikke længere ledig. Opdater siden, og vælg en anden periode."
                    : "Bookingen kunne ikke oprettes. Kontakt udlejeren.")
                return
            }
            const bookingId = response.id
            const loading = document.querySelector("#loading")
            loading.style.display = "flex"
            const quickRes = await fetch("vibrantPaymentLink.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    "price": price,
                    "id": bookingId,
                    "db": db
                })
            }).then(response => {
                return response.json()
            })
            if (!quickRes || quickRes.error || !quickRes.url) {
                // No tenant Vibrant key or Vibrant issued no link: stop instead of opening "undefined".
                loading.style.display = "none"
                // release the hold; if api.php refuses, the hold lapses when it expires
                await updateBooking(db, bookingId, "rejected")
                alert("Betalingslinket kunne ikke oprettes. Kontakt udlejeren.")
                return
            }
            // open payment window in a new windows
            window.open(quickRes.url, '', 'height=700,width=500')

            // get status every other second for 180 seconds, one request at a time: the booking is approved or rejected once
            let i = 0
            let polling = false
            let settled = false
            let interval
            const pollPayment = async () => {
                const status = await fetch(`vibrantPaymentIntent.php?id=${quickRes.id}`,{
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    body: JSON.stringify({
                        "db": db
                    })
                }).then(response => {
                    return response.json()
                }).catch(() => ({})) // no answer this time: ask again at the next tick

                if(status.state === "succeeded"){
                    settled = true
                    clearInterval(interval)
                    loading.style.display = "none"
                    // approving invoices the order; say thank you and mail the confirmation only when api.php did it
                    const approval = await updateBooking(db, bookingId, "approved")
                    if (!approval.ok) {
                        main.innerHTML = `
                            <div class="w-2/3 mx-auto text-white text-center mt-4">
                                <h3>Betalingen er gennemført, men bookingen kunne ikke bekræftes.</h3>
                                <p>Kontakt udlejeren, og oplys booking nr. ${Number(bookingId)}.</p>
                            </div>
                        `
                        return
                    }
                    main.innerHTML = `
                        <div class="w-2/3 mx-auto text-white text-center mt-4">
                            <h3>Tak for din bestilling!</h3>
                            <p id="mailStatus">Sender ordrebekræftelsen på mail ...</p>
                        </div>
                    `
                    // sendMail.php answers sent: true only when the confirmation went out. Say it was mailed only then.
                    const emailRes = await fetch(`sendMail.php`,{
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json"
                        },
                        body: JSON.stringify({
                            "booking_id": bookingId,
                            "price": price,
                            "product_id": product.id,
                            "start_date": startDate,
                            "end_date": endDate,
                            "db": db,
                        })
                    }).then(response => {
                        return response.json()
                    }).catch(() => ({}))
                    document.querySelector("#mailStatus").textContent = emailRes && emailRes.sent === true
                        ? "Vi har sendt en ordrebekræftelse mail med ordre."
                        : "Ordrebekræftelsen kunne ikke sendes på mail. Kontakt udlejeren."
                }else if(status.state === "failed"){
                    settled = true
                    clearInterval(interval)
                    loading.style.display = "none"
                    alert("Betaling afvist")
                    const rejection = await updateBooking(db, bookingId, "rejected")
                    if (!rejection.ok) {
                        alert(`Bookingen kunne ikke annulleres. Kontakt udlejeren, og oplys booking nr. ${Number(bookingId)}.`)
                    }
                    location.reload()
                }else if(i >= 95){
                    settled = true
                    clearInterval(interval)
                    loading.style.display = "none"
                    alert("Timeout")
                    const rejection = await updateBooking(db, bookingId, "timeout")
                    if (!rejection.ok) {
                        alert(`Bookingen kunne ikke annulleres. Kontakt udlejeren, og oplys booking nr. ${Number(bookingId)}.`)
                    }
                    location.reload()
                }
            }
            interval = setInterval(() => {
                i++
                if (polling || settled) { // the previous status request is still waiting, or the booking is settled
                    return
                }
                polling = true
                pollPayment().finally(() => {
                    polling = false
                })
            }, 2000)
        })
    })
}

const calculatePrice = (product, unitAmount) => {
    const productPrice = product.price * 0.8
    let paidWeeks = unitAmount
    let discountPeriods = []
    let discountAmount = []
    let i = -1
    let discount = 0.00
    let discountAmountValue = 0.00
    let rabatart = ""
    let price = 0
    if (product.m_antal !== "" && product.m_rabat !== "" && product.m_antal !== "0" && product.m_rabat !== "0") {
        if (product.m_antal.includes("")) {
            discountPeriods = product.m_antal.split("")
            discountAmount = product.m_rabat.split("")
        } else {
            discountPeriods[0] = product.m_antal
            discountAmount[0] = product.m_rabat
        }

        discountPeriods.forEach((period) => {
            if(Number(period) <= Number(paidWeeks)){
                i++
            }
        })

        if (i > -1) {
            if (product.m_type === "percent") {
                discount = discountAmount[i]
                price = productPrice * paidWeeks
                discountAmountValue = (productPrice * discount) / 100
                discountAmountValue = discountAmountValue * paidWeeks
                rabatart = "percent"
            } else {
                discount = discountAmount[i]
                price = productPrice * paidWeeks
                discountAmountValue = discount * paidWeeks
                rabatart = "amount"
            }
        } else {
            price = productPrice * paidWeeks
            discountAmountValue = 0.00
            discount = 0.00
            rabatart = ""
        }
    } else {
        price = productPrice * paidWeeks
        discountAmountValue = 0.00
        discount = 0.00
        rabatart = ""
    }
    console.log("paid weeks: ", paidWeeks, "", "price: ", price, "discount: ", discount, "discountAmountValue: ", discountAmountValue, "rabatart: ", rabatart)
    sum = (price - discountAmountValue) * 1.25
    return sum
}

// Create a state management system
const appState = {
    currentView: 'products', // 'products', 'price', 'calendar'
    selectedProduct: null,
    selectedWeeks: 1,
    calculatedPrice: 0,
    db: null,
    
    // Method to change views
    navigateTo(view, data = {}) {
      // Save any provided data to state
      Object.keys(data).forEach(key => {
        if (this[key] !== undefined) {
          this[key] = data[key]
        }
      })
      
      // Update current view
      this.currentView = view
      
      // Render the new view
      this.render()
    },
    
    // Render the current view based on state
    async render() {
      const main = document.querySelector('.main')
      main.innerHTML = '' // Clear current content
      
      switch(this.currentView) {
        case 'products':
          const productsResult = await productsView(main, this.db)
          this.attachProductsEventListeners(productsResult)
          break
        case 'price':
          // Calculate price based on current state
          this.calculatedPrice = Math.round(calculatePrice(this.selectedProduct, this.selectedWeeks))
          const priceResult = await priceView(main, this.selectedProduct, this.calculatedPrice)
          this.attachPriceEventListeners(priceResult)
          break
        case 'calendar':
          const calendarResult = await calendarView(main, this.selectedProduct, this.selectedWeeks, this.calculatedPrice, this.db)
          this.attachCalendarEventListeners(calendarResult)
          break
      }
    },
    
    // Attach event listeners for the products view
    attachProductsEventListeners(result) {
      const products = result.products
      const productsBtn = document.querySelectorAll('.products')
      
      productsBtn.forEach((item) => {
        item.addEventListener('click', (e) => {
          e.preventDefault()
          const id = e.target.id
          const product = products.find(product => product.product_id == id)
          
          if (product) {
            // Reset to the first period amount when selecting a new product
            let unitAmount = product.periods[0].amount
            let price = calculatePrice(product, unitAmount)
            price = Math.round(price)
            
            this.navigateTo('price', {
              selectedProduct: product,
              selectedWeeks: unitAmount,
              calculatedPrice: price
            })
          }
        })
      })
    },
    
    // Attach event listeners for the price view
    attachPriceEventListeners(result) {
      const unitButtons = document.querySelectorAll('.weeks')
      const weekPrice = document.querySelector('.week-price')
      const priceHTML = document.querySelector('.price')
      const next = document.querySelector('.next')
      const prev = document.querySelector('.prev')
      
      // Update the display to match current state
      if(this.selectedProduct.unit.toLowerCase() === "dag") {
        weekPrice.innerHTML = `${this.selectedWeeks} ${this.selectedWeeks == 1 ? 'dag' : 'dage'}`
      } else {
        weekPrice.innerHTML = `${this.selectedWeeks} ${this.selectedWeeks == 1 ? 'uge' : 'uger'}`
      }
      
      // Highlight the currently selected button
      unitButtons.forEach(button => {
        if(button.id == this.selectedWeeks) {
          button.classList.add('bg-blue-700')
          button.classList.remove('bg-blue-500')
        }
      })
      
      if (prev) {
        prev.addEventListener('click', (e) => {
          e.preventDefault()
          this.navigateTo('products')
        })
      }
      
      unitButtons.forEach(button => {
        button.addEventListener('click', (e) => {
          e.preventDefault()
          
          // Reset all buttons to default style
          unitButtons.forEach(btn => {
            btn.classList.add('bg-blue-500')
            btn.classList.remove('bg-blue-700')
          })
          
          // Highlight the clicked button
          button.classList.add('bg-blue-700')
          button.classList.remove('bg-blue-500')
          
          const id = button.id
          this.selectedWeeks = id
          
          if(this.selectedProduct.unit.toLowerCase() === "dag"){
            weekPrice.innerHTML = `${id} ${id == 1 ? 'dag' : 'dage'}`
          } else {
            weekPrice.innerHTML = `${id} ${id == 1 ? 'uge' : 'uger'}`
          }
          
          this.calculatedPrice = Math.round(calculatePrice(this.selectedProduct, id))
          priceHTML.innerHTML = this.calculatedPrice
        })
      })
      
      next.addEventListener('click', (e) => {
        e.preventDefault()
        this.navigateTo('calendar')
      })
    },
    
    // Attach event listeners for the calendar view
    attachCalendarEventListeners(result) {
      const backButton = document.querySelector('.prev')
      const rental = document.querySelector('.rental')
      
      backButton.addEventListener('click', (e) => {
        e.preventDefault()
        // The weeks value is already stored in appState.selectedWeeks
        // So we can just navigate back to the price view
        this.navigateTo('price')
      })
    },
    
    // Initialize the application
    init(db) {
      this.db = db
      this.render()
    }
  }
  
  // Modified main function to use the routing system
  const main = async () => {
    // get url parameters
    // the account index.php validated (public_tenant_db); the link itself can carry ?db= / ?id= more than once
    const db = window.saldiBookingDb
    
    // Initialize app with database ID
    appState.init(db)
  }
  
  main()