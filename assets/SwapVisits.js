'use strict';

import $ from "jquery";
import { Modal } from "bootstrap";
import Ajax from "./Ajax";
import Response from "./Response";

class SwapVisits {

    static showConfirmation = () => {
        const visitA = $("#swap-visit-a").val();
        const visitB = $("#swap-visit-b").val();

        if (!visitA || !visitB) {
            Response.showToast("Välj två besök.", false);
            return;
        }

        if (visitA === visitB) {
            Response.showToast("Välj två olika besök.", false);
            return;
        }

        const labelA = $("#swap-visit-a option:selected").text().trim();
        const labelB = $("#swap-visit-b option:selected").text().trim();
        $("#swap-visits-confirm-text").text(labelA + ' ↔ ' + labelB);

        Modal.getOrCreateInstance("#swap-visits-confirm-modal").show();
    };

    static swap = () => {
        Modal.getOrCreateInstance("#swap-visits-confirm-modal").hide();

        Ajax.createNew()
            .setUrl("/api/swap-visits")
            .addToData("visit_a", $("#swap-visit-a").val())
            .addToData("visit_b", $("#swap-visit-b").val())
            .setSuccessHandler(() => {
                Response.showToast("Besöken bytte grupper", true);
                Response.reloadPage();
            })
            .send();
    };
}

export default SwapVisits;
