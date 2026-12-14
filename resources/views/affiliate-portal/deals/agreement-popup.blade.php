{{-- Submit a Referral: asked when the Google rating is below the minimum or unknown (submit-deal.js opens it). --}}
<dialog class="agreement-popup" id="agreementPopup" aria-labelledby="agreementPopupTitle" aria-describedby="agreementPopupText">
    <h2 id="agreementPopupTitle">Send the agreement?</h2>
    <p id="agreementPopupText"></p>
    <div class="agreement-popup-actions">
        <button type="button" class="portal-btn" data-agreement="1">Yes, send agreement</button>
        <button type="button" class="portal-btn portal-btn-ghost" data-agreement="0">No, save without it</button>
    </div>
    <button type="button" class="link-btn" data-agreement-cancel>Go back to the form</button>
</dialog>
