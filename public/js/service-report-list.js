function createServiceReportList(renderReports) {
    const $modal = $('#serviceReportListModal');
    const $search = $modal.find('#service-report-search');
    const $filter = $modal.find('#service-report-filter');
    const $tableScroll = $modal.find('.paginated-table-scroll');
    const $controls = $(`
        <nav aria-label="Service report pages" class="table-pagination d-flex flex-wrap align-items-center justify-content-between border-top px-3 py-2">
            <span role="status"></span>
            <div>
                <button type="button" class="btn btn-outline-secondary btn-sm" disabled>Previous</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" disabled>Next</button>
            </div>
        </nav>
    `);
    $tableScroll.after($controls);
    const $message = $controls.find('[role="status"]');
    const $previous = $controls.find('button').eq(0);
    const $next = $controls.find('button').eq(1);
    let page = 1;
    let hasNext = false;
    let request;
    let searchTimer;

    async function load(target = page) {
        clearTimeout(searchTimer);
        if (request) request.abort();
        $previous.add($next).prop('disabled', true);
        $message.text('Loading reports…');
        const pending = $.getJSON('../backend/api/service_api.php', {
            action: 'getReportPage',
            page: target,
            search: $search.val(),
            status: $filter.val() || 'All'
        });
        request = pending;

        try {
            const response = await pending;
            if (request !== pending) return;
            if (!response.success) throw new Error('Report list request failed');
            const { reports, currentPage, totalPages, hasNext: more, hasPending } = response.data;
            if (!reports.length && currentPage > 1) return load(currentPage - 1);

            renderReports(reports);
            $tableScroll.scrollTop(0);
            page = Math.max(1, currentPage);
            hasNext = more;
            $message.text(reports.length
                ? `Page ${currentPage} of ${totalPages}`
                : 'Page 0 of 0 · No matching reports.');
            $('#report-badge').toggle(hasPending).toggleClass('blink-badge', hasPending);
        } catch (error) {
            if (request === pending) {
                $message.text('Unable to load reports. Reopen the list to retry.');
            }
        } finally {
            if (request === pending) {
                request = null;
                $previous.prop('disabled', page <= 1);
                $next.prop('disabled', !hasNext);
            }
        }
    }

    $search.on('input', () => {
        if (request) {
            const previous = request;
            request = null;
            previous.abort();
        }
        clearTimeout(searchTimer);
        $previous.add($next).prop('disabled', true);
        searchTimer = setTimeout(() => load(1), 250);
    });
    $filter.on('change', () => load(1));
    $previous.on('click', () => load(page - 1));
    $next.on('click', () => load(page + 1));
    return load;
}
