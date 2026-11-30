<x-help-guide :title="__('Owner guide')" :summary="__('Setting up :business and running it day to day. Work through the sections in order the first time.', ['business' => $business])">
    <section>
        <h3>{{ __('1. Your business') }}</h3>
        <p>{{ __('Settings →') }} <b>{{ __('Business profile') }}</b></p>
        <ul>
            <li>{{ __('Name, logo and colours: what staff and customers see, and what prints on receipts.') }}</li>
            <li>{{ __('Receipt message: a line at the bottom of every receipt, e.g. "Thank you, come again!".') }}</li>
            <li>{{ __('TIN: your GRA tax number, printed on receipts when you charge tax.') }}</li>
            <li>{{ __('Look of the staff app: Light or Dark for everyone. Each person can still switch Dark mode on or off for themselves from the menu under their name. Receipts and printouts always stay light.') }}</li>
        </ul>
        <p>{{ __('Settings →') }} <b>{{ __('Modules') }}</b>: {{ __('switch on only what you use (delivery, market list and profit, stock, promotions…). A module that\'s off disappears completely, and its data is kept if you switch it back on.') }}</p>
    </section>

    <section>
        <h3>{{ __('2. Branches') }}</h3>
        <p><b>{{ __('Branches') }}</b>: {{ __('each branch\'s address, phone and opening hours. Use') }} <b>{{ __('Working Hours') }}</b> {{ __('for different hours on different days.') }}</p>
    </section>

    <section>
        <h3>{{ __('3. The menu') }}</h3>
        <ol>
            <li><b>{{ __('Categories') }}</b>: {{ __('the groups on the POS, e.g. Wraps, Rice, Drinks.') }}</li>
            @restaurant<li><b>{{ __('Modifiers') }}</b>: {{ __('choices like size, sauce or extras, with any extra price. Make them once, use them on many items.') }}</li>@endrestaurant
            <li><b>{{ __('Menu Editor') }}</b>: {{ __('each item\'s name, price, picture and modifiers.') }}</li>
            <li><b>{{ __('Item availability') }}</b>: {{ __('switch an item off at a branch when it runs out, and back on later.') }}</li>
        </ol>
        @unlessrestaurant
            <ul>
                <li><b>{{ __('Import') }}</b> {{ __('(on Products): add or update your whole list from a spreadsheet. Download the template, fill it in, upload. Nothing is saved until every row is right.') }}</li>
                <li>{{ __('Each product: a product code (made for you if blank), its barcode (scan it into the field), what it\'s sold by, its cost price, and pack sizes with their own price and barcode.') }}</li>
                @module('variants')<li><b>{{ __('Sizes and colours') }}</b>: {{ __('on a product, list its sizes and colours; each one gets its own price, barcode and stock.') }}</li>@endmodule
                @module('weighed_items')<li><b>{{ __('Sold by weight') }}</b>: {{ __('the price is per kg; give it the code it has on your label scale, and set what the labels carry under Settings.') }}</li>@endmodule
                @module('serials')<li><b>{{ __('Has serial numbers') }}</b>: {{ __('phones and electronics; set the warranty in months. Units already on the shelf: add their serials on Stock levels, Serials.') }}</li>@endmodule
                @pharmacy<li>{{ __('Medicines: set the medicine class (OTC, Pharmacy medicine, Prescription only, Controlled), generic name, strength, form and FDA number.') }}</li>@endpharmacy
            </ul>
        @endrestaurant
        <p class="tip">{{ __('Prices are in cedis. If you charge tax, decide first whether your prices include it (see Tax below).') }}</p>
    </section>

    <section>
        <h3>{{ __('4. Your team') }}</h3>
        <p><b>{{ __('Users') }}</b> → <b>{{ __('Add user') }}</b>: {{ __('name, email and role at a branch. They get a temporary password and choose their own when they first sign in.') }}</p>
        <ul>
            <li><b>{{ __('Staff') }}</b>: {{ __('take orders and work the kitchen board. Each gets a Staff ID; set their') }} <b>{{ __('PIN') }}</b> {{ __('on their user page so they can sign in at a counter.') }}</li>
            <li><b>{{ __('Manager') }}</b>: {{ __('runs a branch: menu availability, staff PINs, refunds, reports.') }}</li>
            <li><b>{{ __('General manager') }}</b> / <b>{{ __('Owner') }}</b>: {{ __('every branch, settings and money reports.') }}</li>
        </ul>
    </section>

    <section>
        <h3>{{ __('5. Counters (tills)') }}</h3>
        <p>{{ __('Settings →') }} <b>{{ __('Counters') }}</b>. {{ __('With no counters a branch has one shared till. Add a counter for each till or device and each gets its own starting cash, sales and cash-up.') }}</p>
        <ol>
            <li>{{ __('Add a counter, e.g. "Counter 1".') }}</li>
            <li>{{ __('On the device that will be that till, sign in as a manager, open Counters and tap') }} <b>{{ __('Use this device as Counter 1') }}</b>.</li>
            <li>{{ __('From then on, staff sign in on that device with Staff ID and PIN.') }}</li>
        </ol>
    </section>

    <section>
        <h3>{{ __('6. Printers') }}</h3>
        <p>{{ __('Settings →') }} <b>{{ __('Printers') }}</b> {{ __('(one branch at a time).') }}</p>
        <ol>
            <li>{{ __('Add the receipt printer and the kitchen printer: network (its IP address, from the printer\'s status slip) or USB. Tick the cash drawer if one is plugged into the receipt printer.') }}</li>
            <li>{{ __('For printing without a print dialog, install the print agent on the branch\'s Windows PC:') }} <b>{{ __('Download for Windows') }}</b>, {{ __('then enter the connection code shown on the page.') }}</li>
            <li>{{ __('Tap') }} <b>{{ __('Print a test page') }}</b> {{ __('for each printer.') }}</li>
            <li>{{ __('Pick each counter\'s receipt printer on the Counters page.') }}</li>
        </ol>
    </section>

    @unlessrestaurant
        <section>
            <h3>{{ __('Stock') }}</h3>
            <ul>
                <li><b>{{ __('Receive stock') }}</b>: {{ __('when a delivery comes, add what arrived and what it cost. With a purchase order, receive it from Purchase orders (in parts if it comes in parts). The latest cost becomes the cost price.') }}</li>
                <li><b>{{ __('Stock levels') }}</b>: {{ __('what each branch has, and the level to warn at. A new product needs its level when you add it.') }}</li>
                <li><b>{{ __('Prices at each branch') }}</b>: {{ __('if branches charge differently, switch on Settings → Prices, then set each branch\'s shop and online price on the product\'s page. Open sales show a changed price before payment.') }}</li>
                <li><b>{{ __('Stock alerts') }}</b>: {{ __('when something falls below its level, you get a text, and you, your general managers and the branch\'s managers and stock managers get a notification. The Dashboard lists what\'s low and what\'s expiring; tap Get alerts on this device there on each phone or computer that should get them.') }}</li>
                <li><b>{{ __('Stock counts') }}</b>: {{ __('count the shelf and enter it; stock is put right when you finish. If you find more of a product with an expiry date than the system had, enter their expiry date.') }}</li>
                <li><b>{{ __('Transfers') }}</b>: {{ __('send stock to another branch; it arrives when they confirm.') }}</li>
                <li><b>{{ __('Stock reports') }}</b>: {{ __('profit by product, the value of your stock, and what isn\'t selling.') }}</li>
                <li><b>{{ __('Has expiry date') }}</b>: {{ __('switch it on for a product that goes off (food, drinks, cosmetics; every medicine has it). It\'s received with its batch number and expiry date, the soonest to expire is sold first, and expired stock can\'t be sold.') }} <b>{{ __('Expiry') }}</b> {{ __('shows what\'s due to expire (you get a text every Monday).') }}</li>
                @pharmacy
                    <li><b>{{ __('Controlled drugs register') }}</b> {{ __('prints the register.') }}</li>
                @endpharmacy
                <li>{{ __('Managers handle stock at their branch, as well as you.') }}</li>
            </ul>
            <p>{{ __('Settings: how many days after a sale items can be returned (0 for no returns at the till).') }}</p>
        </section>
    @endrestaurant

    @pharmacy
        <section>
            <h3>{{ __('NHIS and insurance') }}</h3>
            <p><b>{{ __('Claims') }}</b> → <b>{{ __('Schemes and prices') }}</b>: {{ __('add NHIS and each insurer you take (with any co-pay), and import each one\'s price list. Only items with a scheme price are covered.') }}</p>
            <p><b>{{ __('Claims') }}</b>: {{ __('each sale billed to a scheme is a claim. Export a scheme\'s month to submit, mark them submitted, then record payments or rejections. The top shows what each scheme still owes.') }}</p>
        </section>
    @endpharmacy

    @module('customer_credit')
        <section>
            <h3>{{ __('Customer credit') }}</h3>
            <p><b>{{ __('Customer credit') }}</b> → <b>{{ __('Open an account') }}</b>: {{ __('for a regular customer or company, with a credit limit. Staff sell On account at the till; you see who owes what and how long, print statements, and record bank or cheque payments.') }}</p>
        </section>
    @endmodule

    @module('tax')
        <section>
            <h3>{{ __('7. Tax') }}</h3>
            <p>{{ __('Settings →') }} <b>{{ __('Tax') }}</b>. {{ __('List the taxes you charge and their rates, and say whether your menu prices already include them or tax is added on top. Only food is taxed, never delivery fees. Check your rates with GRA or your accountant. Changes apply to new orders only.') }}</p>
        </section>
    @endmodule

    <section>
        <h3>{{ __('Day to day') }}</h3>
        <ul>
            <li><b>{{ __('Reports and invoices') }}</b> → <b>{{ __('Sales') }}</b>: {{ __('today\'s sales by payment method and by till, and each till\'s cash-up against what it recorded.') }}</li>
            <li><b>{{ __('Invoices and sales') }}</b>: {{ __('a sales report for any dates, to download as PDF or spreadsheet.') }}</li>
            @module('market_list')
                <li><b>{{ __('Market list') }}</b>: {{ __('record purchases and approve them; then') }} <b>{{ __('Profit') }}</b> {{ __('shows sales minus what you spent.') }}</li>
            @endmodule
            @module('tax')
                <li><b>{{ __('Tax') }}</b> {{ __('report: tax charged per tax and per day, for filing.') }}</li>
            @endmodule
            <li><b>{{ __('Order History') }}</b>: {{ __('find any order, reprint its receipt.') }}</li>
            @module('refunds')
                <li><b>{{ __('Refunds') }}</b>: {{ __('staff request, a manager approves.') }}</li>
            @endmodule
        </ul>
        <p class="tip">{{ __('Sales figures are always before tax and exclude delivery fees: they\'re what the business earned.') }}</p>
    </section>
</x-help-guide>
