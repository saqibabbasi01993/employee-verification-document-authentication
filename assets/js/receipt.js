/**
 * "Print verification receipt" button on the document verification page (2.0.0).
 * While printing, only the verification block is printed (see .evda-printing in public.css).
 */
( function () {
    'use strict';

    function done() {
        document.documentElement.classList.remove( 'evda-printing' );
    }

    document.addEventListener( 'click', function ( event ) {
        var button = event.target && event.target.closest ? event.target.closest( '.evda-receipt-btn' ) : null;
        if ( ! button ) {
            return;
        }
        event.preventDefault();
        document.documentElement.classList.add( 'evda-printing' );
        window.print();
    } );

    window.addEventListener( 'afterprint', done );
}() );
