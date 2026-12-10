import $ from "jquery";
import Ajax from "./Ajax";
import Response from "./Response";
import { Modal } from "bootstrap";

class VisualCalendar {

    constructor() {
        this.topics = $('#visual-calendar-topics').data('topics') || [];
        this.mapping = $('#visual-calendar-mapping').data('mapping') || {};
    }

    parse = () => {
        this.hideError();
        this.clearTable();
        this.clearResult();
        this.clearDiff();

        let data;
        try {
            data = JSON.parse($('#message-textarea').val());
        } catch (e) {
            this.showError('Ogiltig JSON: ' + e.message);
            return;
        }

        if (data === null || typeof data !== 'object' || Array.isArray(data)) {
            this.showError('JSON måste vara ett objekt, t.ex. {"03-03.jpg": "blue-blue"}');
            return;
        }

        const values = [...new Set(
            Object.values(data)
                .map(v => (v === null || v === undefined) ? '' : String(v).trim())
                .filter(v => v !== '')
        )];

        if (values.length === 0) {
            this.showError('Inga värden hittades.');
            return;
        }

        this.render(values);
    }

    render = (values) => {
        const $tbody = $('#visual-calendar-table tbody').empty();

        values.forEach(value => {
            const $typeSelect = $('<select class="form-select type-select"></select>')
                .append($('<option value="topic">Topic</option>'))
                .append($('<option value="other">Other</option>'));

            const $detailCell = $('<td class="detail-cell"></td>');
            const $row = $('<tr></tr>')
                .attr('data-value', value)
                .append($('<td class="value-cell"></td>').text(value))
                .append($('<td></td>').append($typeSelect))
                .append($detailCell)
                .appendTo($tbody);

            this.prefill($row, $typeSelect, $detailCell, this.mapping[value]);
        });

        $('#visual-calendar-table').removeClass('d-none');
        $('#visual-calendar-save-button').removeClass('d-none');
    }

    prefill = ($row, $typeSelect, $detailCell, saved) => {
        let control = this.buildTopicSelect();

        if (saved && saved.type === 'other') {
            $typeSelect.val('other');
            control = this.buildOtherInput().val(saved.text || '');
        } else if (saved && saved.type === 'topic') {
            if (this.topics.some(t => String(t.id) === String(saved.topic_id))) {
                control.val(String(saved.topic_id));
            } else {
                $row.addClass('table-warning')
                    .attr('title', 'Det sparade ämnet finns inte längre eller är inte aktivt');
            }
        }

        $detailCell.append(control);
    }

    collect = () => {
        const mapping = {};
        $('#visual-calendar-table tbody tr').each((i, el) => {
            const $row = $(el);
            const value = $row.attr('data-value');
            if ($row.find('.type-select').val() === 'topic') {
                mapping[value] = {type: 'topic', topic_id: parseInt($row.find('.topic-select').val(), 10)};
            } else {
                mapping[value] = {type: 'other', text: $row.find('.other-input').val()};
            }
        });

        return mapping;
    }

    save = () => {
        this.hideError();
        const mapping = this.collect();

        Ajax.createNew()
            .setUrl('/admin/convert-visual-calendar/save')
            .addToData('mapping', JSON.stringify(mapping))
            .addToData('source', $('#message-textarea').val())
            .setSuccessHandler((response) => {
                this.mapping = mapping;
                this.entries = response.entries;
                this.days = response.days;
                this.renderResult(response.adjustments, response.warnings);
                Response.showToast('Pluppkalendern sparades', true);
            })
            .setFailureHandler((xhr) => {
                const error = xhr.responseJSON && xhr.responseJSON.error;
                this.showError(error || 'Sparandet misslyckades');
            })
            .send();
    }

    saveStatus = () => {
        this.hideError();

        Ajax.createNew()
            .setUrl('/admin/convert-visual-calendar/save-status')
            .addToData('mapping', JSON.stringify(this.collect()))
            .addToData('source', $('#message-textarea').val())
            .setSuccessHandler((response) => {
                this.renderWarnings(response.warnings);
                Response.showToast('Pluppkalenderns status sparades i ' + response.filename, true);
            })
            .setFailureHandler((xhr) => {
                const error = xhr.responseJSON && xhr.responseJSON.error;
                this.showError(error || 'Sparandet misslyckades');
            })
            .send();
    }

    diffStatus = () => {
        this.hideError();

        if ($('#visual-calendar-table tbody tr').length === 0) {
            this.showError('Läs in kalendern först');
            return;
        }

        Ajax.createNew()
            .setUrl('/admin/convert-visual-calendar/diff')
            .addToData('mapping', JSON.stringify(this.collect()))
            .addToData('source', $('#message-textarea').val())
            .setSuccessHandler((response) => {
                this.renderWarnings(response.warnings);
                this.renderDiff(response.filename, response.changes);
            })
            .setFailureHandler((xhr) => {
                const error = xhr.responseJSON && xhr.responseJSON.error;
                this.showError(error || 'Jämförelsen misslyckades');
            })
            .send();
    }

    renderDiff = (filename, changes) => {
        this.clearDiff();
        $('#visual-calendar-diff-filename').text(filename);
        $('#visual-calendar-diff-title').removeClass('d-none');

        if (!changes || changes.length === 0) {
            $('#visual-calendar-diff-note').removeClass('d-none');
            return;
        }

        const typeLabels = {added: 'Tillagd', removed: 'Borttagen', changed: 'Ändrad'};
        const $tbody = $('#visual-calendar-diff-table tbody').empty();

        changes.forEach(change => {
            $('<tr></tr>')
                .attr('data-date', change.date)
                .append($('<td></td>').text(change.label).attr('title', change.date))
                .append($('<td></td>').text(change.user))
                .append($('<td></td>').text(typeLabels[change.type] || change.type))
                .append($('<td></td>').text(change.from === null ? '–' : change.from))
                .append($('<td></td>').text(change.to === null ? '–' : change.to))
                .appendTo($tbody);
        });

        $('#visual-calendar-diff-table').removeClass('d-none');
    }

    clearDiff = () => {
        $('#visual-calendar-diff-title').addClass('d-none');
        $('#visual-calendar-diff-filename').text('');
        $('#visual-calendar-diff-table').addClass('d-none').find('tbody').empty();
        $('#visual-calendar-diff-note').addClass('d-none');
    }

    renderResult = (adjustments, warnings) => {
        this.clearResult();
        this.renderWarnings(warnings);

        if (!adjustments || adjustments.length === 0) {
            $('#visual-calendar-result-note').removeClass('d-none');
            return;
        }

        const $tbody = $('#visual-calendar-result-table tbody').empty();
        adjustments.forEach(adjustment => {
            $('<tr></tr>')
                .attr('data-date', adjustment.date)
                .attr('data-topic-id', adjustment.topic_id)
                .append($('<td></td>').text(adjustment.label).attr('title', adjustment.date))
                .append($('<td></td>').text(adjustment.topic))
                .append(
                    $('<td></td>').append(
                        $('<input type="number" min="0" step="1" class="form-control nr-of-visits-input">').val(adjustment.suggested)
                    )
                )
                .appendTo($tbody);
        });

        $('#visual-calendar-result-table').removeClass('d-none');
    }

    renderWarnings = (warnings) => {
        if (!warnings || warnings.length === 0) {
            return;
        }

        const $warnings = $('#visual-calendar-warnings').removeClass('d-none').empty();
        warnings.forEach(warning => {
            $warnings.append($('<div></div>').text(warning));
        });
    }

    collectOverrides = () => {
        const overrides = {};
        $('#visual-calendar-result-table tbody tr').each((i, el) => {
            const $row = $(el);
            const value = parseInt($row.find('.nr-of-visits-input').val(), 10);
            if (!isNaN(value)) {
                overrides[$row.attr('data-date') + '|' + $row.attr('data-topic-id')] = value;
            }
        });

        return overrides;
    }

    persist = () => {
        this.hideError();
        Modal.getOrCreateInstance('#visual-calendar-confirm-modal').show();
    }

    persistVisits = () => {
        this.hideError();

        const $button = $('#visual-calendar-confirm-persist-button').prop('disabled', true);

        Ajax.createNew()
            .setUrl('/admin/convert-visual-calendar/persist')
            .addToData('mapping', JSON.stringify(this.collect()))
            .addToData('source', $('#message-textarea').val())
            .addToData('overrides', JSON.stringify(this.collectOverrides()))
            .setSuccessHandler((response) => {
                this.renderWarnings(response.warnings);
                this.hideConfirmModal();
                Response.showToast(response.created + ' besök skapades', true);
            })
            .setFailureHandler((xhr) => {
                this.hideConfirmModal();
                const error = xhr.responseJSON && xhr.responseJSON.error;
                this.showError(error || 'Sparandet misslyckades');
            })
            .send();
    }

    hideConfirmModal = () => {
        $('#visual-calendar-confirm-persist-button').prop('disabled', false);
        Modal.getOrCreateInstance('#visual-calendar-confirm-modal').hide();
    }

    downloadOtherCsv = () => {
        this.hideError();

        if ($('#visual-calendar-table tbody tr').length === 0) {
            this.showError('Läs in kalendern först');
            return;
        }

        Ajax.createNew()
            .setUrl('/admin/convert-visual-calendar/other-csv')
            .addToData('mapping', JSON.stringify(this.collect()))
            .addToData('source', $('#message-textarea').val())
            .setSuccessHandler((response) => {
                this.renderWarnings(response.warnings);
                this.download(response.filename, response.csv);
            })
            .setFailureHandler((xhr) => {
                const error = xhr.responseJSON && xhr.responseJSON.error;
                this.showError(error || 'CSV-filen kunde inte skapas');
            })
            .send();
    }

    download = (filename, csv) => {
        const blob = new Blob([csv], {type: 'text/csv;charset=utf-8'});
        const url = URL.createObjectURL(blob);
        const $link = $('<a></a>').attr('href', url).attr('download', filename).appendTo('body');

        $link[0].click();
        $link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 0);
    }

    clearResult = () => {
        $('#visual-calendar-result-table').addClass('d-none').find('tbody').empty();
        $('#visual-calendar-result-note').addClass('d-none');
        $('#visual-calendar-warnings').addClass('d-none').empty();
    }

    onTypeChange = (e) => {
        const $select = $(e.currentTarget);
        const $cell = $select.closest('tr').find('.detail-cell');
        const control = $select.val() === 'topic' ? this.buildTopicSelect() : this.buildOtherInput();

        $cell.empty().append(control);
    }

    buildTopicSelect = () => {
        const $select = $('<select class="form-select topic-select"></select>');
        this.topics.forEach(topic => {
            $select.append($('<option></option>').val(topic.id).text(topic.label));
        });

        return $select;
    }

    buildOtherInput = () => {
        return $('<input type="text" class="form-control other-input">');
    }

    clearTable = () => {
        $('#visual-calendar-table').addClass('d-none').find('tbody').empty();
        $('#visual-calendar-save-button').addClass('d-none');
    }

    showError = (message) => {
        $('#visual-calendar-error').text(message).removeClass('d-none');
    }

    hideError = () => {
        $('#visual-calendar-error').addClass('d-none').text('');
    }
}

export default VisualCalendar;
