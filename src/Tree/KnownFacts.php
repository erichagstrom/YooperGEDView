<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * The facts the program knows by their tags: the 395 PhpGedView has a name for, in every language alike. A
 * fact or an event of the file's own kind ("1 EVEN", "2 TYPE ...") is indexed under its kind when the kind is
 * one of these (decision 252).
 */
final class KnownFacts
{
    private const array TAGS = [
        'ABBR', 'ADDR', 'ADR1', 'ADR2', 'ADOP', 'AFN', 'AGE', 'AGNC', 'ALIA', 'ANCE', 'ANCI', 'ANUL', 'ASSO', 'AUTH',
        'BAPL', 'BAPM', 'BARM', 'BASM', 'BIRT', 'BLES', 'BLOB', 'BURI', 'CALN', 'CAST', 'CAUS', 'CEME', 'CENS',
        'CHAN', 'CHAR', 'CHIL', 'CHR', 'CHRA', 'CITY', 'CONF', 'CONL', 'COPR', 'CORP', 'CREM', 'CTRY', 'DATA', 'DATE',
        'DEAT', 'DESC', 'DESI', 'DEST', 'DIV', 'DIVF', 'DSCR', 'EDUC', 'EMIG', 'ENDL', 'ENGA', 'EVEN', 'FAM', 'FAMC',
        'FAMF', 'FAMS', 'FCOM', 'FILE', 'FORM', 'GIVN', 'GRAD', 'HUSB', 'IDNO', 'IMMI', 'LEGA', 'MARB', 'MARC',
        'MARL', 'MARR', 'MARS', 'MEDI', 'NAME', 'NATI', 'NATU', 'NCHI', 'NICK', 'NMR', 'NOTE', 'NPFX', 'NSFX', 'OBJE',
        'OCCU', 'ORDI', 'ORDN', 'PAGE', 'PEDI', 'PLAC', 'PHON', 'POST', 'PROB', 'PROP', 'PUBL', 'QUAY', 'REPO',
        'REFN', 'RELA', 'RELI', 'RESI', 'RESN', 'RETI', 'RFN', 'RIN', 'ROLE', 'SEX', 'SLGC', 'SLGS', 'SOUR', 'SPFX',
        'SSN', 'STAE', 'STAT', 'SUBM', 'SUBN', 'SURN', 'TEMP', 'TEXT', 'TIME', 'TITL', 'TYPE', 'WIFE', 'WILL',
        '_EMAIL', 'EMAIL', '_TODO', '_UID', '_PRIM', '_DBID', 'STAT:DATE', 'DATA:DATE', 'NAME:_HEB', 'PLAC:_HEB',
        'TITL:_HEB', 'NAME:ROMN', 'PLAC:ROMN', 'TITL:ROMN', 'NAME:FONE', 'PLAC:FONE', 'TITL:FONE', 'SHARED_NOTE',
        'FAMC:HUSB:SURN', 'FAMC:WIFE:SURN', 'FAMC:HUSB:BIRT:PLAC', 'FAMC:WIFE:BIRT:PLAC', 'FAMC:MARR:PLAC',
        'FAMC:HUSB:OCCU', ':BIRT:PLAC', 'FAMS:MARR:PLAC', 'FAMS:MARR:DATE', 'FAMS:SPOUSE:DEAT:PLAC', 'FAMC:HUSB:GIVN',
        'FAMS:SPOUSE:BIRT:PLAC', 'FAMC:WIFE:GIVN', 'FAMC:HUSB:FAMC:HUSB:GIVN', 'FAMC:WIFE:FAMC:WIFE:GIVN',
        'FAMC:WIFE:FAMC:HUSB:GIVN', 'FAMC:HUSB:FAMC:WIFE:GIVN', 'FAMS:CHIL:BIRT:PLAC', 'FAMS:NOTE', 'FAMS:CENS:DATE',
        'FAMS:CENS:PLAC', 'FAMS:DIV:DATE', 'FAMS:DIV:PLAC', 'FAMS:SLGS:DATE', 'FAMS:SLGS:PLAC', 'FAMS:SLGS:TEMP',
        'BIRT:PLAC', 'BIRT:DATE', 'BIRT:SOUR', 'DEAT:PLAC', 'DEAT:DATE', 'DEAT:SOUR', 'CHR:PLAC', 'CHR:DATE',
        'CHR:SOUR', 'CONF:PLAC', 'CONF:DATE', 'CONF:SOUR', 'BAPM:PLAC', 'BAPM:DATE', 'BAPM:SOUR', '_BRTM:PLAC',
        '_BRTM:DATE', '_BRTM:SOUR', 'BARM:PLAC', 'BARM:DATE', 'BARM:SOUR', 'BASM:PLAC', 'BASM:DATE', 'BASM:SOUR',
        'BURI:PLAC', 'BURI:DATE', 'BURI:SOUR', 'FCOM:PLAC', 'FCOM:DATE', 'FCOM:SOUR', 'MARB:PLAC', 'MARB:DATE',
        'MARB:SOUR', 'MARR:PLAC', 'MARR:DATE', 'MARR:SOUR', 'ENGA:PLAC', 'ENGA:DATE', 'ENGA:SOUR', '_MDCL', '_DEG',
        '_MILT', '_SEPR', '_DETS', 'CITN', '_FA1', '_FA2', '_FA3', '_FA4', '_FA5', '_FA6', '_FA7', '_FA8', '_FA9',
        '_FA10', '_FA11', '_FA12', '_FA13', '_MREL', '_FREL', '_MSTAT', '_MEND', '_NAMS', 'FAX', 'FACT', 'WWW', 'MAP',
        'LATI', 'LONG', 'FONE', 'ROMN', '_NAME', 'URL', '_URL', '_HEB', '_SCBK', '_TYPE', '_SSHOW', '_SUBQ', '_BIBL',
        'EMAL', '_ADPF', '_ADPM', '_AKAN', '_AKA', '_BRTM', '_COML', '_EYEC', '_FNRL', '_HAIR', '_HEIG', '_HOL',
        '_INTE', '_MARI', '_MBON', '_MEDC', '_MILI', '_NMR', '_NLIV', '_NMAR', '_PRMN', '_WEIG', '_YART', '_MARNM',
        '_MARNM_SURN', '_STAT', 'COMM', 'MARR_CIVIL', 'MARR_RELIGIOUS', 'MARR_PARTNERS', 'MARR_UNKNOWN', '_HNM',
        '_DEAT_SPOU', '_BURI_SPOU', '_CREM_SPOU', '_BIRT_CHIL', '_CHR_CHIL', '_BAPM_CHIL', '__BRTM_CHIL',
        '_ADOP_CHIL', '_MARR_CHIL', '_MARB_CHIL', '_DEAT_CHIL', '_BURI_CHIL', '_CREM_CHIL', '_BIRT_GCHI', '_CHR_GCHI',
        '_BAPM_GCHI', '__BRTM_GCHI', '_ADOP_GCHI', '_MARR_GCHI', '_MARB_GCHI', '_DEAT_GCHI', '_BURI_GCHI',
        '_CREM_GCHI', '_BIRT_GGCH', '_CHR_GGCH', '_BAPM_GGCH', '__BRTM_GGCH', '_ADOP_GGCH', '_MARR_GGCH',
        '_MARB_GGCH', '_DEAT_GGCH', '_BURI_GGCH', '_CREM_GGCH', '_MARR_FATH', '_MARB_FATH', '_DEAT_FATH',
        '_BURI_FATH', '_CREM_FATH', '_MARR_FAMC', '_MARB_FAMC', '_MARR_MOTH', '_MARB_MOTH', '_DEAT_MOTH',
        '_BURI_MOTH', '_CREM_MOTH', '_BIRT_SIBL', '_CHR_SIBL', '_BAPM_SIBL', '__BRTM_SIBL', '_ADOP_SIBL',
        '_MARR_SIBL', '_MARB_SIBL', '_DEAT_SIBL', '_BURI_SIBL', '_CREM_SIBL', '_BIRT_HSIB', '_CHR_HSIB', '_BAPM_HSIB',
        '__BRTM_HSIB', '_ADOP_HSIB', '_MARR_HSIB', '_MARB_HSIB', '_DEAT_HSIB', '_BURI_HSIB', '_CREM_HSIB',
        '_BIRT_NEPH', '_CHR_NEPH', '_BAPM_NEPH', '__BRTM_NEPH', '_ADOP_NEPH', '_MARR_NEPH', '_MARB_NEPH',
        '_DEAT_NEPH', '_BURI_NEPH', '_CREM_NEPH', '_DEAT_GPAR', '_BURI_GPAR', '_CREM_GPAR', '_DEAT_GGPA',
        '_BURI_GGPA', '_CREM_GGPA', '_BIRT_FSIB', '_CHR_FSIB', '_BAPM_FSIB', '__BRTM_FSIB', '_ADOP_FSIB',
        '_MARR_FSIB', '_MARB_FSIB', '_DEAT_FSIB', '_BURI_FSIB', '_CREM_FSIB', '_BIRT_MSIB', '_CHR_MSIB', '_BAPM_MSIB',
        '__BRTM_MSIB', '_ADOP_MSIB', '_MARR_MSIB', '_MARB_MSIB', '_DEAT_MSIB', '_BURI_MSIB', '_CREM_MSIB',
        '_BIRT_COUS', '_CHR_COUS', '_BAPM_COUS', '__BRTM_COUS', '_ADOP_COUS', '_MARR_COUS', '_MARB_COUS',
        '_DEAT_COUS', '_BURI_COUS', '_CREM_COUS', '_FAMC_EMIG', '_FAMC_RESI', '_THUM', '_PGVU', 'SERV', '_GEDF',
    ];

    public static function has(string $tag): bool
    {
        return in_array($tag, self::TAGS, true);
    }
}
