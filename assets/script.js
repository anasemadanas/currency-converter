const fromCurrency = document.getElementById("fromCurrency");
const toCurrency = document.getElementById("toCurrency");
const amountInput = document.getElementById("amount");
const liveRate = document.getElementById("liveRate");
const livePreview = document.getElementById("livePreview");

function updateFlag(select) {
    if (!select) return;
    const flag = select.selectedOptions[0]?.dataset.flag;
    const target = document.getElementById(select.dataset.flagTarget);
    if (flag && target) target.textContent = flag;
}

function formatAmount(value, currency) {
    return new Intl.NumberFormat(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }).format(value) + " " + currency;
}

if (fromCurrency && toCurrency) {
    const swapButton = document.getElementById("swapButton");
    const converterForm = document.getElementById("converterForm");
    let activeRequest;
    let refreshTimer;

    async function refreshQuote() {
        if (activeRequest) activeRequest.abort();
        if (refreshTimer) window.clearTimeout(refreshTimer);
        activeRequest = new AbortController();
        liveRate.textContent = "Loading the latest exchange rate…";
        livePreview.hidden = true;

        try {
            const query = new URLSearchParams({ from: fromCurrency.value, to: toCurrency.value });
            const response = await fetch("rate.php?" + query, {
                headers: { Accept: "application/json" },
                signal: activeRequest.signal
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || "Exchange rates are temporarily unavailable.");

            const lastUpdate = new Date(data.lastUpdated * 1000);
            const staleNote = data.stale
                ? " Cached rate is stale because the provider could not be reached."
                : "";
            liveRate.textContent = "1 " + fromCurrency.value + " = "
                + Number(data.rate).toPrecision(7) + " " + toCurrency.value
                + " · Provider updated " + lastUpdate.toLocaleString()
                + (data.stale ? " · Stale cached rate" : " · Current provider data");
            liveRate.classList.toggle("is-stale", Boolean(data.stale));
            const refreshDelay = data.stale
                ? 5 * 60 * 1000
                : Math.max(1000, data.nextUpdate * 1000 - Date.now() + 1000);
            refreshTimer = window.setTimeout(refreshQuote, refreshDelay);

            const amount = Number(amountInput?.value);
            if (Number.isFinite(amount) && amount > 0) {
                livePreview.textContent = formatAmount(amount, fromCurrency.value)
                    + " ≈ " + formatAmount(amount * Number(data.rate), toCurrency.value)
                    + staleNote;
                livePreview.hidden = false;
                livePreview.classList.toggle("is-stale", Boolean(data.stale));
            }
        } catch (error) {
            if (error.name === "AbortError") return;
            liveRate.textContent = error.message || "Exchange rates are temporarily unavailable. Please try again.";
            liveRate.classList.remove("is-stale");
            livePreview.hidden = true;
            refreshTimer = window.setTimeout(refreshQuote, 60 * 1000);
        }
    }

    function filterOptions(search, select) {
        const query = search.value.trim().toLocaleLowerCase();
        for (const option of select.options) {
            option.hidden = query !== "" && !option.textContent.toLocaleLowerCase().includes(query);
        }
        if (select.selectedOptions[0]?.hidden) {
            const firstVisible = Array.from(select.options).find(option => !option.hidden);
            if (firstVisible) select.value = firstVisible.value;
        }
        updateFlag(select);
        refreshQuote();
    }

    for (const [searchId, select] of [["fromSearch", fromCurrency], ["toSearch", toCurrency]]) {
        const search = document.getElementById(searchId);
        search?.addEventListener("input", () => filterOptions(search, select));
    }

    fromCurrency.addEventListener("change", () => {
        updateFlag(fromCurrency);
        refreshQuote();
    });
    toCurrency.addEventListener("change", () => {
        updateFlag(toCurrency);
        refreshQuote();
    });
    amountInput?.addEventListener("input", refreshQuote);
    swapButton?.addEventListener("click", () => {
        [fromCurrency.value, toCurrency.value] = [toCurrency.value, fromCurrency.value];
        updateFlag(fromCurrency);
        updateFlag(toCurrency);
        refreshQuote();
    });
    converterForm?.addEventListener("submit", () => {
        const button = document.getElementById("convertButton");
        if (button) {
            button.disabled = true;
            button.textContent = "Converting…";
        }
    });

    updateFlag(fromCurrency);
    updateFlag(toCurrency);
    refreshQuote();
    saveGuestConversion();
}

function openHistoryDb() {
    return new Promise((resolve, reject) => {
        if (!("indexedDB" in window)) {
            reject(new Error("This browser does not support local conversion history."));
            return;
        }

        const request = indexedDB.open("smart-currency-converter-history", 1);
        request.onupgradeneeded = () => {
            const database = request.result;
            if (!database.objectStoreNames.contains("conversions")) {
                const store = database.createObjectStore("conversions", { keyPath: "id" });
                store.createIndex("scope", "scope", { unique: false });
                store.createIndex("createdAt", "createdAt", { unique: false });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(new Error("Browser history could not be opened."));
    });
}

async function saveGuestConversion() {
    const result = document.getElementById("conversionResult");
    if (!result || result.dataset.scope !== "guest") return;

    const record = {
        id: "guest:" + result.dataset.createdAt + ":" + Math.random().toString(36).slice(2),
        scope: "guest",
        amount: Number(result.dataset.amount),
        from: result.dataset.from,
        to: result.dataset.to,
        rate: Number(result.dataset.rate),
        converted: Number(result.dataset.converted),
        createdAt: result.dataset.createdAt,
        stale: result.dataset.stale === "true"
    };

    try {
        const database = await openHistoryDb();
        const transaction = database.transaction("conversions", "readwrite");
        transaction.objectStore("conversions").put(record);
        await new Promise((resolve, reject) => {
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(new Error("Conversion could not be saved in this browser."));
            transaction.onabort = () => reject(new Error("Conversion could not be saved in this browser."));
        });
        database.close();
        renderGuestHistory();
    } catch (error) {
        const recentRows = document.getElementById("guestRecentRows");
        if (recentRows) recentRows.innerHTML = '<tr><td colspan="6" class="empty-state"></td></tr>';
        const message = document.querySelector("#guestRecentRows .empty-state");
        if (message) message.textContent = error.message;
    }
}

function readGuestConversions() {
    return openHistoryDb().then(database => new Promise((resolve, reject) => {
        const transaction = database.transaction("conversions", "readonly");
        const request = transaction.objectStore("conversions").index("scope").getAll("guest");
        request.onsuccess = () => {
            database.close();
            resolve(request.result);
        };
        request.onerror = () => {
            database.close();
            reject(new Error("Browser history could not be loaded."));
        };
    }));
}

function renderRows(target, records) {
    target.replaceChildren();
    if (records.length === 0) {
        const row = target.insertRow();
        const cell = row.insertCell();
        cell.colSpan = target.closest("table").tHead.rows[0].cells.length;
        cell.className = "empty-state";
        cell.textContent = "No conversions match these filters.";
        return;
    }

    for (const record of records) {
        const row = target.insertRow();
        const values = [
            record.from,
            record.to,
            formatAmount(Number(record.amount), record.from),
            formatAmount(Number(record.converted), record.to),
            "1 " + record.from + " = " + Number(record.rate).toPrecision(7) + " " + record.to
                + (record.stale ? " (stale)" : ""),
            new Date(record.createdAt).toLocaleString()
        ];
        for (const value of values) row.insertCell().textContent = value;
    }
}

async function renderGuestHistory() {
    const recentRows = document.getElementById("guestRecentRows");
    const historyRows = document.getElementById("guestHistoryRows");
    const summary = document.getElementById("guestHistorySummary");
    if (!recentRows && !historyRows) return;

    try {
        const records = await readGuestConversions();
        records.sort((left, right) => new Date(right.createdAt) - new Date(left.createdAt));
        if (recentRows) renderRows(recentRows, records.slice(0, 5));

        if (!historyRows) return;
        const currency = document.getElementById("guestCurrencyFilter").value;
        const sort = document.getElementById("guestSortFilter").value;
        const filtered = records.filter(record => !currency || record.from === currency || record.to === currency);
        if (sort === "asc") filtered.reverse();

        const pageSize = 20;
        const pageCount = Math.max(1, Math.ceil(filtered.length / pageSize));
        window.guestHistoryPage = Math.min(window.guestHistoryPage || 1, pageCount);
        const start = (window.guestHistoryPage - 1) * pageSize;
        renderRows(historyRows, filtered.slice(start, start + pageSize));
        summary.textContent = filtered.length + " matching conversion" + (filtered.length === 1 ? "" : "s")
            + " · Page " + window.guestHistoryPage + " of " + pageCount;
        document.getElementById("guestPrev").disabled = window.guestHistoryPage <= 1;
        document.getElementById("guestNext").disabled = window.guestHistoryPage >= pageCount;
    } catch (error) {
        if (recentRows) {
            recentRows.replaceChildren();
            const row = recentRows.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 6;
            cell.className = "empty-state";
            cell.textContent = error.message;
        }
        if (summary) summary.textContent = error.message;
    }
}

for (const id of ["guestCurrencyFilter", "guestSortFilter"]) {
    document.getElementById(id)?.addEventListener("change", () => {
        window.guestHistoryPage = 1;
        renderGuestHistory();
    });
}
document.getElementById("guestPrev")?.addEventListener("click", () => {
    window.guestHistoryPage = Math.max(1, (window.guestHistoryPage || 1) - 1);
    renderGuestHistory();
});
document.getElementById("guestNext")?.addEventListener("click", () => {
    window.guestHistoryPage = (window.guestHistoryPage || 1) + 1;
    renderGuestHistory();
});
renderGuestHistory();
