<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

function inspry_toolkit_faqs(){
?>
    <div class="atp-option">
        <?php inspry_toolkit_page_header_html();?>
        <div class="atp-body-content">
            <div class="atp-head">
                <h1 class="atp-heding">Frequently Asked Questions</h1>
            </div>
            <div class="atp-faq-content">
                <div class="atp-faq-drawer">
                    <input class="atp-faq-drawer__trigger" id="atp-faq-drawer-01" type="checkbox" checked/>
                    <label class="atp-faq-drawer__title" for="atp-faq-drawer-01"> What is Inspry Toolkit?</label>
                    <div class="atp-faq-drawer__content-wrapper">
                        <div class="atp-faq-drawer__content">
                            <p>Inspry Toolkit is a lightweight, modular plugin built by Inspry, a WordPress and WooCommerce agency. We use it on the websites we manage. It keeps the security, clean-up, notification and maintenance settings for a site in one place. It was made with performance in mind and replaces the need for dozens of small plugins that may add bloat or conflict with each other.</p>
                        </div>
                    </div>
                </div>

                <div class="atp-faq-drawer">
                    <input class="atp-faq-drawer__trigger" id="atp-faq-drawer-02" type="checkbox" />
                    <label class="atp-faq-drawer__title" for="atp-faq-drawer-02"> Who is Inspry Toolkit for?</label>
                    <div class="atp-faq-drawer__content-wrapper">
                        <div class="atp-faq-drawer__content">
                            <p>We built it for the websites in our care. It is also free for anyone who looks after WordPress websites and wants the same dependable setup on each of them: agencies, freelancers, IT departments and site owners.</p>
                        </div>
                     </div>
                </div>
                <div class="atp-faq-drawer">
                    <input class="atp-faq-drawer__trigger" id="atp-faq-drawer-03" type="checkbox" />
                    <label class="atp-faq-drawer__title" for="atp-faq-drawer-03">What if I lock myself out of the Inspry Toolkit interface?</label>
                    <div class="atp-faq-drawer__content-wrapper">
                        <div class="atp-faq-drawer__content">
                            <p>We have you covered. Simply go to 'domain.com/wp-admin/admin.php?page=inspry-agency-toolkit&rescue=email' where 'domain.com' is the WordPress website root domain and 'email' is the email associated with your WordPress admin user account. This will send a new email to your email address with a link to reset the 'Limit the users who can view the Inspry Toolkit Settings Page' setting. This way all WordPress admin users can access the Inspry Toolkit interface. You can then re-select the users who should be able to access the interface in that setting.</p>
                        </div>
                     </div>
                </div>
        </div>
    </div>
<?php
}
