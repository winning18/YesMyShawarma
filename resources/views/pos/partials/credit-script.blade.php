{{-- On account at the till (R10): merged into posTerminal(). --}}
<script>
    function creditTillState() {
        return {
            creditQuery: '', creditResults: [], creditAccount: null, creditStaffCode: '', creditPin: '',
            creditPayOpen: false, creditPayAccount: null, creditPayAmount: '', creditPayMethod: 'cash', creditPayReference: '', creditPayMessage: null, creditPayError: null,

            async searchCredit() {
                const q = this.creditQuery.trim();
                if (q.length < 2) { this.creditResults = []; return; }
                const r = await fetch(@js(route('dashboard.pos.credit-accounts')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                this.creditResults = r.ok ? (await r.json()).accounts : [];
            },

            creditOverLimit() {
                if (!this.creditAccount) return false;
                const total = this.subtotal - this.displayedDiscount() + this.tax().added - (('payer' in this && this.payer) ? this.payer.owes : 0);
                return total > this.creditAccount.available;
            },

            async takeCreditPayment() {
                this.creditPayError = null;
                try {
                    const r = await fetch(@js(route('dashboard.pos.credit-payments')), { method: 'POST', headers: this.headers(), body: JSON.stringify({
                        credit_account_id: this.creditPayAccount.id, amount: this.creditPayAmount, method: this.creditPayMethod, reference: this.creditPayReference,
                    }) });
                    const payload = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(window.failureMessage(r, payload));
                    this.creditPayMessage = payload.message;
                } catch (e) {
                    this.creditPayError = window.explainError(e);
                }
            },
        };
    }
</script>
