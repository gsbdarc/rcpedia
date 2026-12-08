<?php
// Included by siteFooter(); outputs static public links only.
$footerBase = rtrim($base, '/');
?>
<div role="contentinfo" aria-label="RCpedia and Stanford footer">
<div class="wrapped-footer-host">
<template shadowrootmode="open">
<link rel="stylesheet" href="<?= escaped($footerBase . '/wrapped-footer.css?v=3') ?>">
<div id="custom-local-su-footer" class="custom-local-su-footer">
<div class="su-local-footer ">
    <div class="su-local-footer__columns">
        <div class="su-local-footer__cell1">
            <!-- Logo and Text Section -->
            <div class="su-local-footer__logo-text">
                <div class="su-lockup__cell1">
                    <div class="su-lockup__logo-wrapper">
                        <a class="md-header__button md-logo" href="https://gsbresearchhub.sites.stanford.edu">
                            <img class="logo-img" src="<?= escaped($footerBase . '/gsb-footer-logo.png') ?>"
                                alt="Research Hub">
                        </a>
                    </div>
                </div>
                <div class="su-local-footer__cell1-text">
                    <span id="local-footer-span1">Research Computing Resources</span>
                    <span id="local-footer-span2">Research Hub</span>
                </div>
            </div>

            <!-- Link Section -->
            <div class="su-local-footer__cell1-link">
                <a class="su-button--secondary su-button--arrow" id="join-slack-btn" href="https://app.slack.com/client/T0DGNR8SY/C01JXJ6U4E5">
                    <span>Join the #gsb-yen-users</span>
                    <div class="inline-icon"></div>
                    <span>Slack Channel</span>
                </a>
            </div>
        </div>
        <div class="su-local-footer__cell2">
            <div class="su-wysiwyg-text config-pages stanford-local-footer su-local-foot-pr-co text-long label-hidden">
                <h2 class="local-footer-h2">Support Units</h2>
                <ul>
                    <li><a href="https://gsbresearchhub.stanford.edu/support-units/business-library" target="_blank" rel="noopener noreferrer" data-entity-type="node"
                            class="su-link su-link--external" data-entity-substitution="canonical">Business Library</a>
                    </li>
                    <li><a href="https://gsbresearchhub.stanford.edu/support-units/data-acquisition-and-governance" target="_blank" rel="noopener noreferrer" data-entity-type="node"
                            class="su-link su-link--external" data-entity-substitution="canonical">Data Acquisition and
                            Governance</a></li>
                    <li><a href="https://gsbresearchhub.stanford.edu/support-units/darc" target="_blank" rel="noopener noreferrer" data-entity-type="node" class="su-link su-link--external"
                            data-entity-substitution="canonical">Data, Analytics, and Research Computing</a></li>
                    <li><a href="https://gsbresearchhub.stanford.edu/support-units/behavioral-lab" target="_blank" rel="noopener noreferrer" data-entity-type="node"
                            class="su-link su-link--external" data-entity-substitution="canonical">Behavioral Lab</a>
                    </li>
                    <li><a href="https://gsbresearchhub.stanford.edu/support-units/research-operations" target="_blank" rel="noopener noreferrer" data-entity-type="node"
                            class="su-link su-link--external" data-entity-substitution="canonical">Research
                            Operations</a></li>
                </ul>
            </div>
        </div>
        <div class="su-local-footer__cell3">
            <div class="su-wysiwyg-text config-pages stanford-local-footer su-local-foot-tr-co text-long label-hidden">
                <h2 class="local-footer-h2">Related Links</h2>
                <ul>
                    <li><a href="https://gsbresearchhub.stanford.edu/" target="_blank" rel="noopener noreferrer" class="su-link su-link--external"
                        data-extlink="">GSB Research Hub</a></li>
                    <li><a href="https://gsbresearchhub-intranet.stanford.edu/" target="_blank" rel="noopener noreferrer" class="su-link su-link--external"
                            data-extlink="">AI Intranet</a></li>
                    <li><a href="https://gsbpreserve.stanford.edu" target="_blank" rel="noopener noreferrer" class="su-link su-link--external"
                            data-extlink="">Stanford GSB Preserve</a></li>
                    <li><a href="https://gsb.stanford.edu" target="_blank" rel="noopener noreferrer" class="su-link su-link--external" data-extlink="">GSB
                            Site</a></li>
                    <li><a href="https://mygsb.stanford.edu" target="_blank" rel="noopener noreferrer" class="su-link su-link--external" data-extlink="">MyGSB</a>
                    </li>
                    <li><a href="https://tlhub.stanford.edu/" target="_blank" rel="noopener noreferrer" class="su-link su-link--external" data-extlink="">Teaching
                            and Learning Hub</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>
</div>
</template>
</div>
<div class="wrapped-footer-host">
<template shadowrootmode="open">
<link rel="stylesheet" href="<?= escaped($footerBase . '/wrapped-footer.css?v=3') ?>">
<div id="custom-global-su-footer" class="custom-global-su-footer">
<!-- GLOBAL FOOTER -->
<div class="su-global-footer">
    <div class="su-global-footer__container">
        <div class="su-global-footer__brand"><a class="su-logo"
                href="https://www.stanford.edu">Stanford<br>University</a></div>
        <div class="su-global-footer__content">
            <nav aria-label="global footer menu">
                <ul class="su-global-footer__menu su-global-footer__menu--global">
                    <li><a href="https://www.stanford.edu">Stanford Home</a></li>
                    <li><a href="https://visit.stanford.edu/plan/">Maps &amp; Directions</a></li>
                    <li><a href="https://www.stanford.edu/search/">Search Stanford</a></li>
                    <li><a href="https://emergency.stanford.edu">Emergency Info</a></li>
                </ul>
                <ul class="su-global-footer__menu su-global-footer__menu--policy">
                    <li><a href="https://www.stanford.edu/site/terms/" title="Terms of use for sites">Terms of Use</a>
                    </li>
                    <li><a href="https://www.stanford.edu/site/privacy/" title="Privacy and cookie policy">Privacy</a>
                    </li>
                    <li><a href="https://uit.stanford.edu/security/copyright-infringement"
                            title="Report alleged copyright infringement">Copyright</a></li>
                    <li><a href="https://adminguide.stanford.edu/chapter-1/subchapter-5/policy-1-5-4"
                            title="Ownership and use of Stanford trademarks and images">Trademarks</a></li>
                    <li><a href="http://exploredegrees.stanford.edu/nonacademicregulations/nondiscrimination/"
                            title="Non-discrimination policy">Non-Discrimination</a></li>
                    <li><a href="https://www.stanford.edu/site/accessibility"
                            title="Report web accessibility issues">Accessibility</a></li>
                </ul>
            </nav>
            <div class="su-global-footer__copyright"><span>© Stanford University.</span><span>&nbsp; Stanford,
                    California 94305.</span></div>
        </div>
    </div>
</div>
</div>
</template>
</div>
</div>
