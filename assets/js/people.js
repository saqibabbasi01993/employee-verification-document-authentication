/**
 * "People are called" (2.2.0): the same rewording as EVDA_People::reword() in PHP,
 * for the texts in the plugin's admin and block editor scripts.
 *
 * Loaded only when Settings > General has another word than "Employees".
 */
( function () {
    'use strict';

    var cfg = window.EVDA_PEOPLE;
    if ( ! cfg || ! cfg.words || ! window.wp || ! wp.hooks ) {
        return;
    }
    var w       = cfg.words;
    var BRAND   = /Employee Verification(?=:| &| plugin| Plugin| setup| backup|\)|\. If )/g;
    var PEOPLE  = new RegExp( '(^|[^\\w{\\[])(?:(an?)(\\s+))?(employee)(\\(s\\)|s(?!\\w))?(?![\\w}])(?=(\\s+(?:' + cfg.nouns + ')\\b)?)', 'gi' );
    var CAPITAL = /[A-Z\u00C0-\u00D6\u00D8-\u00DE\u0391-\u03A9\u0410-\u042F]/;

    /** Lower case, except words with capitals of their own ("HR contact"). */
    function lower( text ) {
        return text.replace( /\S+/g, function ( word ) {
            return CAPITAL.test( word.slice( 1 ) ) ? word : word.toLowerCase();
        } );
    }

    function ucfirst( text ) {
        return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
    }

    function takesAn( word ) {
        if ( /^(uni|us[aeu]|eu|one\b|once\b)/i.test( word ) ) {
            return false;
        }
        if ( /^(hour|honou?r|honest|heir)/i.test( word ) || /^[FHLMNRSX][A-Z]/.test( word ) ) {
            return true;
        }
        return /^[aeiou]/i.test( word );
    }

    function reword( text ) {
        text = text.split( 'in the staff records of' ).join( 'in the ' + lower( w.attr ) + ' records of' );
        text = text.split( 'discover staff by' ).join( 'discover ' + lower( w.plural ) + ' by' );
        if ( ! /employee/i.test( text ) ) {
            return text;
        }
        text = text.replace( BRAND, '\u0001' );
        text = text.replace( PEOPLE, function ( match, lead, article, space, word, suffix, noun, offset, whole ) {
            var next;
            suffix = ( suffix || '' ).toLowerCase();
            if ( 's' === suffix ) {
                next = w.plural;
            } else if ( '(s)' === suffix ) {
                next = w.plural === w.singular + 's' ? w.singular + '(s)' : w.plural;
            } else {
                next = noun ? w.attr : w.singular;
            }
            if ( 'E' !== word.charAt( 0 ) ) {
                next = lower( next );
            } else {
                var start = offset + lead.length + ( article ? article.length + space.length : 0 );
                if ( /(^|[.!?]\s+|\n)$/.test( whole.slice( 0, start ) ) && /^\s+[a-z%]/.test( whole.slice( start + word.length + suffix.length ) ) ) {
                    next = ucfirst( lower( next ) );
                }
            }
            return lead + ( article ? article.charAt( 0 ) + ( takesAn( next ) ? 'n' : '' ) + space : '' ) + next;
        } );
        return text.split( '\u0001' ).join( 'Employee Verification' );
    }

    function apply( translation, sources ) {
        if ( 'string' !== typeof translation ) {
            return translation;
        }
        if ( cfg.english || sources.indexOf( translation ) !== -1 ) {
            return reword( translation );
        }
        return cfg.exact && Object.prototype.hasOwnProperty.call( cfg.exact, sources[ 0 ] ) ? cfg.exact[ sources[ 0 ] ] : translation;
    }

    ( cfg.domains || [] ).forEach( function ( domain ) {
        wp.hooks.addFilter( 'i18n.gettext_' + domain, 'evda/people', function ( translation, text ) {
            return apply( translation, [ text ] );
        } );
        wp.hooks.addFilter( 'i18n.gettext_with_context_' + domain, 'evda/people', function ( translation, text ) {
            return apply( translation, [ text ] );
        } );
        wp.hooks.addFilter( 'i18n.ngettext_' + domain, 'evda/people', function ( translation, single, plural ) {
            return apply( translation, [ single, plural ] );
        } );
    } );
} )();
