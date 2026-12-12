(function () {
    'use strict';
    var form = document.getElementById('ticket-filters');
    var table = document.getElementById('tickets-table');
    var status = document.getElementById('async-status');
    if (!form || !table || !status || !window.fetch) return;

    var body = table.querySelector('tbody');
    var requestNumber = 0;
    var debounceTimer;
    var admin = table.getAttribute('data-is-admin') === '1';

    function cell(row, value) {
        var td = document.createElement('td');
        td.textContent = value == null ? '' : String(value);
        row.appendChild(td);
        return td;
    }

    function badge(row, value, prefix) {
        var td = document.createElement('td');
        var span = document.createElement('span');
        span.className = 'badge ' + prefix + String(value).toLowerCase().replace(/\s+/g, '-');
        span.textContent = value;
        td.appendChild(span);
        row.appendChild(td);
    }

    function render(tickets) {
        body.textContent = '';
        if (!tickets.length) {
            var emptyRow = document.createElement('tr');
            var emptyCell = cell(emptyRow, 'No tickets match these filters.');
            emptyCell.colSpan = admin ? 9 : 7;
            emptyCell.className = 'empty';
            body.appendChild(emptyRow);
            return;
        }

        tickets.forEach(function (ticket) {
            var row = document.createElement('tr');
            var idCell = document.createElement('td');
            var idLink = document.createElement('a');
            idLink.href = 'view_ticket.php?id=' + encodeURIComponent(ticket.ticket_id);
            idLink.textContent = '#' + ticket.ticket_id;
            idCell.appendChild(idLink);
            row.appendChild(idCell);
            if (admin) {
                var submitter = cell(row, ticket.full_name + '\n' + ticket.email);
                submitter.className = 'pre-line';
            }
            var description = cell(row, ticket.category + '\n' + ticket.description);
            description.className = 'pre-line desc';
            badge(row, ticket.priority, 'prio-');
            badge(row, ticket.status, 'st-');
            cell(row, ticket.assignee_name || 'Unassigned');
            var sla = cell(row, ticket.sla_due_at || 'Not set');
            if (ticket.status !== 'Resolved' && ticket.sla_due_at && new Date(ticket.sla_due_at.replace(' ', 'T')) < new Date()) {
                sla.className = 'warn';
                sla.textContent += '\nOverdue';
            }
            cell(row, ticket.created_at);
            if (admin) {
                var actions = document.createElement('td');
                actions.className = 'actions';
                var manage = document.createElement('a');
                manage.className = 'button small-button';
                manage.href = 'view_ticket.php?id=' + encodeURIComponent(ticket.ticket_id);
                manage.textContent = 'Manage';
                actions.appendChild(manage);
                var remove = document.createElement('a');
                remove.className = 'button danger small-button';
                remove.href = 'delete_ticket.php?id=' + encodeURIComponent(ticket.ticket_id);
                remove.textContent = 'Delete';
                actions.appendChild(remove);
                row.appendChild(actions);
            }
            body.appendChild(row);
        });
    }

    function load() {
        var currentRequest = ++requestNumber;
        var query = new URLSearchParams(new FormData(form));
        status.textContent = 'Loading tickets…';
        fetch('api/dashboard.php?' + query.toString(), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            if (!response.ok) throw new Error('Dashboard request failed (' + response.status + ').');
            return response.json();
        }).then(function (result) {
            if (currentRequest !== requestNumber) return;
            if (!result.success || !Array.isArray(result.data)) throw new Error(result.message || 'Invalid dashboard response.');
            render(result.data);
            status.textContent = result.data.length + ' ticket(s) shown.';
        }).catch(function (error) {
            if (currentRequest === requestNumber) status.textContent = error.message;
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        load();
    });
    form.addEventListener('change', load);
    var search = form.querySelector('input[type="search"]');
    if (search) search.addEventListener('input', function () {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(load, 250);
    });
    load();
}());
