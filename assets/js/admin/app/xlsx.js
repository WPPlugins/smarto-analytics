/**
 * Smarto Analytics dashboard: Excel (.xlsx) files written in the browser.
 *
 * An .xlsx file is a zip of a few XML files. This writes them uncompressed,
 * so no library is needed. Text cells are inline strings, never formulas.
 */
( function () {
	'use strict';

	var SA = window.SmartoAnalyticsApp;
	if ( ! SA ) {
		return;
	}

	/* ---------- Zip (stored, no compression) ---------- */

	var CRC_TABLE = ( function () {
		var table = [];
		for ( var n = 0; n < 256; n++ ) {
			var c = n;
			for ( var k = 0; k < 8; k++ ) {
				c = c & 1 ? 0xedb88320 ^ ( c >>> 1 ) : c >>> 1;
			}
			table[ n ] = c >>> 0;
		}
		return table;
	}() );

	function crc32( bytes ) {
		var crc = 0xffffffff;
		for ( var i = 0; i < bytes.length; i++ ) {
			crc = CRC_TABLE[ ( crc ^ bytes[ i ] ) & 0xff ] ^ ( crc >>> 8 );
		}
		return ( crc ^ 0xffffffff ) >>> 0;
	}

	function zip( files ) {
		var encoder = new TextEncoder();
		var now = new Date();
		var time = ( now.getHours() << 11 ) | ( now.getMinutes() << 5 ) | ( now.getSeconds() >> 1 );
		var date = ( ( now.getFullYear() - 1980 ) << 9 ) | ( ( now.getMonth() + 1 ) << 5 ) | now.getDate();
		var parts = [];
		var central = [];
		var offset = 0;

		files.forEach( function ( file ) {
			var name = encoder.encode( file.name );
			var data = encoder.encode( file.data );
			var crc = crc32( data );
			var head = new DataView( new ArrayBuffer( 30 ) );
			head.setUint32( 0, 0x04034b50, true );
			head.setUint16( 4, 20, true );
			head.setUint16( 6, 0x0800, true );
			head.setUint16( 8, 0, true );
			head.setUint16( 10, time, true );
			head.setUint16( 12, date, true );
			head.setUint32( 14, crc, true );
			head.setUint32( 18, data.length, true );
			head.setUint32( 22, data.length, true );
			head.setUint16( 26, name.length, true );
			head.setUint16( 28, 0, true );
			parts.push( head.buffer, name, data );

			var entry = new DataView( new ArrayBuffer( 46 ) );
			entry.setUint32( 0, 0x02014b50, true );
			entry.setUint16( 4, 20, true );
			entry.setUint16( 6, 20, true );
			entry.setUint16( 8, 0x0800, true );
			entry.setUint16( 10, 0, true );
			entry.setUint16( 12, time, true );
			entry.setUint16( 14, date, true );
			entry.setUint32( 16, crc, true );
			entry.setUint32( 20, data.length, true );
			entry.setUint32( 24, data.length, true );
			entry.setUint16( 28, name.length, true );
			entry.setUint32( 42, offset, true );
			central.push( entry.buffer, name );
			offset += 30 + name.length + data.length;
		} );

		var size = central.reduce( function ( sum, part ) {
			return sum + ( part.byteLength !== undefined ? part.byteLength : part.length );
		}, 0 );
		var end = new DataView( new ArrayBuffer( 22 ) );
		end.setUint32( 0, 0x06054b50, true );
		end.setUint16( 8, files.length, true );
		end.setUint16( 10, files.length, true );
		end.setUint32( 12, size, true );
		end.setUint32( 16, offset, true );
		return new Blob( parts.concat( central, [ end.buffer ] ), { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } );
	}

	/* ---------- Sheets ---------- */

	// Style ids in styles.xml below.
	var STYLE = { head: 1, pct: 2, time: 3, money: 4, int: 5, num: 0, title: 6 };

	function esc( value ) {
		return String( value )
			// Characters XML does not allow.
			.replace( /[\u0000-\u0008\u000B\u000C\u000E-\u001F￾￿]/g, '' )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	function colName( index ) {
		var name = '';
		var n = index + 1;
		while ( n > 0 ) {
			var m = ( n - 1 ) % 26;
			name = String.fromCharCode( 65 + m ) + name;
			n = Math.floor( ( n - 1 ) / 26 );
		}
		return name;
	}

	/** A cell is a string, a number, or { v, s } with a style name from STYLE. */
	function cellXml( cell, ref ) {
		if ( null === cell || undefined === cell || '' === cell ) {
			return '';
		}
		var value = cell;
		var style = 0;
		if ( 'object' === typeof cell ) {
			value = cell.v;
			style = STYLE[ cell.s ] || 0;
		}
		if ( 'number' === typeof value && isFinite( value ) ) {
			return '<c r="' + ref + '"' + ( style ? ' s="' + style + '"' : '' ) + '><v>' + value + '</v></c>';
		}
		if ( null === value || undefined === value ) {
			return '';
		}
		return '<c r="' + ref + '" t="inlineStr"' + ( style ? ' s="' + style + '"' : '' ) + '><is><t xml:space="preserve">' + esc( value ) + '</t></is></c>';
	}

	function sheetXml( sheet ) {
		var widths = [];
		sheet.rows.forEach( function ( row ) {
			row.forEach( function ( cell, i ) {
				var text = cell && 'object' === typeof cell ? cell.v : cell;
				var len = null === text || undefined === text ? 0 : String( 'number' === typeof text ? Math.round( text * 100 ) / 100 : text ).length;
				widths[ i ] = Math.min( 60, Math.max( widths[ i ] || 8, len + 2 ) );
			} );
		} );
		var cols = widths.length ? '<cols>' + widths.map( function ( w, i ) {
			return '<col min="' + ( i + 1 ) + '" max="' + ( i + 1 ) + '" width="' + w + '" customWidth="1"/>';
		} ).join( '' ) + '</cols>' : '';
		var view = sheet.freeze ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' + sheet.freeze + '" topLeftCell="A' + ( sheet.freeze + 1 ) + '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '';
		var rows = sheet.rows.map( function ( row, r ) {
			return '<row r="' + ( r + 1 ) + '">' + row.map( function ( cell, c ) {
				return cellXml( cell, colName( c ) + ( r + 1 ) );
			} ).join( '' ) + '</row>';
		} ).join( '' );
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
			'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' + view + cols + '<sheetData>' + rows + '</sheetData></worksheet>';
	}

	var STYLES = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
		'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
		'<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0%"/></numFmts>' +
		'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>' +
		'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' +
		'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' +
		'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
		'<cellXfs count="7">' +
		'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
		'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' +
		'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
		'<xf numFmtId="46" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
		'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
		'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
		'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>' +
		'</cellXfs></styleSheet>';

	/** Sheet names: 31 characters, no []:*?/\, unique, never empty. */
	function sheetNames( sheets ) {
		var used = {};
		return sheets.map( function ( sheet, i ) {
			var base = String( sheet.name || '' ).replace( /[\[\]:*?\/\\]/g, ' ' ).replace( /\s+/g, ' ' ).trim().replace( /^'+|'+$/g, '' ).slice( 0, 31 ) || 'Sheet ' + ( i + 1 );
			var name = base;
			var n = 2;
			while ( used[ name.toLowerCase() ] ) {
				var suffix = ' (' + n++ + ')';
				name = base.slice( 0, 31 - suffix.length ) + suffix;
			}
			used[ name.toLowerCase() ] = true;
			return name;
		} );
	}

	/**
	 * Builds the file. sheets: [ { name, rows: [ [ cell ] ], freeze: header rows } ].
	 *
	 * @return Blob
	 */
	function build( sheets ) {
		var names = sheetNames( sheets );
		var files = [
			{ name: '[Content_Types].xml', data: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' + sheets.map( function ( s, i ) {
				return '<Override PartName="/xl/worksheets/sheet' + ( i + 1 ) + '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			} ).join( '' ) + '</Types>' },
			{ name: '_rels/.rels', data: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' },
			{ name: 'xl/workbook.xml', data: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' + names.map( function ( name, i ) {
				return '<sheet name="' + esc( name ) + '" sheetId="' + ( i + 1 ) + '" r:id="rId' + ( i + 1 ) + '"/>';
			} ).join( '' ) + '</sheets></workbook>' },
			{ name: 'xl/_rels/workbook.xml.rels', data: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' + sheets.map( function ( s, i ) {
				return '<Relationship Id="rId' + ( i + 1 ) + '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' + ( i + 1 ) + '.xml"/>';
			} ).join( '' ) + '<Relationship Id="rId' + ( sheets.length + 1 ) + '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' },
			{ name: 'xl/styles.xml', data: STYLES }
		];
		sheets.forEach( function ( sheet, i ) {
			files.push( { name: 'xl/worksheets/sheet' + ( i + 1 ) + '.xml', data: sheetXml( sheet ) } );
		} );
		return zip( files );
	}

	SA.xlsx = {
		build: build,
		crc32: crc32,
		download: function ( filename, sheets ) {
			var a = SA.h( 'a', { href: URL.createObjectURL( build( sheets ) ), download: filename } );
			document.body.appendChild( a );
			a.click();
			setTimeout( function () {
				URL.revokeObjectURL( a.href );
				a.remove();
			}, 500 );
		}
	};
}() );
