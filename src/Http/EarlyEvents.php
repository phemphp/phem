<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Http;

use Phem\Dom\Attributes;

/**
 * The events of the user while the page streams (see PageStream). The state of the page comes at
 * the end of the stream, and the client starts then. The inline script keeps the events for the
 * client, which sends them when it starts (see assets/src/phem_early_events.js).
 *
 * @internal
 */
final class EarlyEvents
{
    /**
     * It stops each click and submit for a handler of the page before the other listeners get it,
     * and shows the loading state: the client dispatches a copy later, which does the default
     * action too. It does the same for the events of the fields, but a field keeps its last event
     * of each type only: the event sends the value that the field has then. The script does not
     * keep the keys, because a key does nothing useful later. `phemEarlyEvents()` ends the script
     * and returns the events.
     */
    private const SCRIPT = <<<'JS'
        (()=>{const root=document.querySelector("[data-phem-streaming]"),types=["click","dblclick","submit","input","change"],events=[],keep=event=>{const{type,target}=event,field=type==="input"||type==="change",el=root.contains(target)&&(field?target:target.closest?.(`[data-phem-on-${type}]`));if(!el)return;event.stopImmediatePropagation();if(field){const i=events.findIndex(e=>e.target===target&&e.event.type===type);if(i>=0)events.splice(i,1)}else{event.preventDefault();el.setAttribute("aria-busy","true");el.classList.add("phem-loading")}events.push({event,target,el})};for(const type of types)addEventListener(type,keep,true);window.phemEarlyEvents=()=>{for(const type of types)removeEventListener(type,keep,true);delete window.phemEarlyEvents;return events};document.currentScript.remove()})()
        JS;

    /**
     * @param string|null $nonce the CSP nonce of the scripts of the page
     */
    public static function script(?string $nonce = null): string
    {
        return '<script data-phem-early-events'.(null !== $nonce ? ' '.Attributes::attr('nonce', $nonce) : '').'>'.self::SCRIPT.'</script>';
    }
}
