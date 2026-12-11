<?php

# PHP IBAN - http://github.com/globalcitizen/php-iban - LGPLv3

# Global flag by request
$__disable_iiban_gmp_extension=false;

# Verify an IBAN number.
#  If $machine_format_only, do not tolerate unclean (eg. spaces, dashes, leading 'IBAN ' or 'IIBAN ', lower case) input.
#  (Otherwise, input can be printed 'IIBAN xx xx xx...' or 'IBAN xx xx xx...' or machine 'xxxxx' format.)
#  Returns true or false.
function verify_iban($iban,$machine_format_only=false) {

 # First convert to machine format.
 if(!$machine_format_only) { $iban = iban_to_machine_format($iban); }

 # Get country of IBAN
 $country = iban_get_country_part($iban);

 # Test length of IBAN (an unknown country has no length)
 $length = iban_country_get_iban_length($country);
 if($length === false || strlen($iban) !== (int)$length) { return false; }

 # Check the country-specific IBAN format regex, then the checksum
 return (preg_match('/'.iban_country_get_iban_format_regex($country).'/',$iban) === 1 && iban_verify_checksum($iban));
}

# Convert an IBAN to machine format.  To do this, we
# remove IBAN from the start, if present, and remove
# non basic roman letter / digit characters
function iban_to_machine_format($iban) {
 # Fast path: the IBAN is already in machine format (only A-Z and 0-9, no 'IBAN' prefix).
 # This is the common case, because the internal functions normalize their input again.
 if(strncmp($iban,'IBAN',4)!==0 && strncmp($iban,'IIBAN',5)!==0 && strspn($iban,'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789')===strlen($iban)) {
  return $iban;
 }
 # Trim spaces from left and uppercase
 $iban = strtoupper(ltrim($iban));
 # Remove IIBAN or IBAN from start of string, if present
 $iban = preg_replace('/^I?IBAN/','',$iban);
 # Remove all non basic roman letter / digit characters
 return preg_replace('/[^A-Z0-9]/','',$iban);
}

# Convert an IBAN to human format. To do this, we
# simply insert spaces right now, as per the ECBS
# (European Committee for Banking Standards) 
# recommendations available at:
# http://www.europeanpaymentscouncil.eu/knowledge_bank_download.cfm?file=ECBS%20standard%20implementation%20guidelines%20SIG203V3.2.pdf 
function iban_to_human_format($iban) {
 # Remove all spaces
 $iban = str_replace(' ','',$iban);
 # Add spaces every four characters
 return wordwrap($iban,4,' ',true);
}

# Convert an IBAN to obfuscated presentation. To do this, we
# replace the checksum and all subsequent characters with an
# asterisk, except for the final four characters, and then
# return in human format, ie.
#  HU69107000246667654851100005 -> HU** **** **** **** **** **** 0005
# 
# We avoid the checksum as it may be used to infer the rest
# of the IBAN in cases where the country has few valid banks
# and branches, or other information about the account such
# as bank, branch, or date issued is known (where a sequential
# issuance scheme is in use).
# 
# Note that output of this function should be presented with 
# other information to a user, such as the date last used or 
# the date added to their account, in order to better facilitate
# unambiguous relative identification.
function iban_to_obfuscated_format($iban) {
 $iban = iban_to_machine_format($iban);
 # keep the country code and the last four characters
 return iban_to_human_format(substr($iban,0,2) . str_repeat('*',max(0,strlen($iban)-6)) . substr($iban,-4));
}

# Get the country part from an IBAN
function iban_get_country_part($iban) {
 $iban = iban_to_machine_format($iban);
 return substr($iban,0,2);
}

# Get the checksum part from an IBAN
function iban_get_checksum_part($iban) {
 $iban = iban_to_machine_format($iban);
 return substr($iban,2,2);
}

# Get the BBAN part from an IBAN
function iban_get_bban_part($iban) {
 $iban = iban_to_machine_format($iban);
 return substr($iban,4);
}

# Check the checksum of an IBAN - code modified from Validate_Finance PEAR class
function iban_verify_checksum($iban) {
 # convert to machine format
 $iban = iban_to_machine_format($iban);
 # move first 4 chars (countrycode and checksum) to the end of the string
 $tempiban = substr($iban, 4).substr($iban, 0, 4);
 # subsitutute chars
 $tempiban = iban_checksum_string_replace($tempiban);
 # mod97-10
 $result = iban_mod97_10($tempiban);
 # checkvalue of 1 indicates correct IBAN checksum
 if ($result != 1) {
  return false;
 }
 # ISO 13616 check digits are 02 to 98. 00, 01 and 99 give the same MOD97-10 result
 # as 97, 98 and 02, so they also pass the test above and have to be rejected explicitly.
 if (in_array(substr($iban,2,2),array('00','01','99'),true)) {
  return false;
 }
 return true;
}

# Find the correct checksum for an IBAN
#  $iban  The IBAN whose checksum should be calculated
function iban_find_checksum($iban) {
 $iban = iban_to_machine_format($iban);
 # move first 4 chars to right
 $left = substr($iban,0,2) . '00'; # but set right-most 2 (checksum) to '00'
 $right = substr($iban,4);
 # glue back together
 $tmp = $right . $left;
 # convert letters using conversion table
 $tmp = iban_checksum_string_replace($tmp);
 # get mod97-10 output
 $checksum = iban_mod97_10_checksum($tmp);
 # return 98 minus the mod97-10 output, left zero padded to two digits
 return str_pad((98-$checksum),2,'0',STR_PAD_LEFT);
}

# Set the correct checksum for an IBAN
#  $iban  IBAN whose checksum should be set
function iban_set_checksum($iban) {
 $iban = iban_to_machine_format($iban);
 return substr($iban,0,2) . iban_find_checksum($iban) . substr($iban,4);
}

# Character substitution required for IBAN MOD97-10 checksum validation/generation
#  $s  Input string (IBAN)
function iban_checksum_string_replace($s) {
 # A => 10, B => 11, ... Z => 35, built once; strtr() replaces all letters in a single pass
 static $map = null;
 if($map === null) {
  $map = array_combine(range('A','Z'),array_map('strval',range(10,35)));
 }
 return strtr($s,$map);
}

# Same as below but actually returns resulting checksum
function iban_mod97_10_checksum($numeric_representation) {
 # 7 digits at a time: the remainder (at most 2 digits) followed by 7 digits stays
 # below 2^31, so this also works with 32-bit integers
 $checksum = 0;
 $length = strlen($numeric_representation);
 for($position = 0; $position < $length; $position += 7) {
  $checksum = intval($checksum . substr($numeric_representation,$position,7)) % 97;
 }
 return $checksum;
}

# Perform MOD97-10 checksum calculation ('Germanic-level efficiency' version - thanks Chris!)
function iban_mod97_10($numeric_representation) {
 global $__disable_iiban_gmp_extension;
 # prefer php5 gmp extension if available
 if(!($__disable_iiban_gmp_extension) && function_exists('gmp_intval') && $numeric_representation!='') { return gmp_intval(gmp_mod(gmp_init($numeric_representation, 10),'97')) === 1; }

 # manual processing
 return (iban_mod97_10_checksum($numeric_representation) === 1);
}

# Get an array of all the parts from an IBAN
function iban_get_parts($iban) {
 return array(
 	 'checksum'		=>	iban_get_checksum_part($iban),
	 'bban'			=>	iban_get_bban_part($iban),
 	 'bank'			=>	iban_get_bank_part($iban),
	 'country'		=>	iban_get_country_part($iban),
	 'branch'		=>	iban_get_branch_part($iban),
	 'account'		=>	iban_get_account_part($iban),
	 'nationalchecksum'	=>	iban_get_nationalchecksum_part($iban)
        );
}

# Get the Bank ID (institution code) from an IBAN
function iban_get_bank_part($iban) {
 return _iban_get_bban_part_by_offsets($iban,'bankid');
}

# Get the Branch ID (sort code) from an IBAN
function iban_get_branch_part($iban) {
 return _iban_get_bban_part_by_offsets($iban,'branchid');
}

# Get the (branch-local) account ID from an IBAN
function iban_get_account_part($iban) {
 $iban = iban_to_machine_format($iban);
 $country = substr($iban,0,2);
 $start = iban_country_get_branchid_stop_offset($country);
 if((string)$start === '') {
  $start = iban_country_get_bankid_stop_offset($country);
 }
 if((string)$start !== '') {
  $bban = substr($iban,4);
  return substr($bban,$start+1);
 }
 return '';
}

# Get the national checksum part from an IBAN
function iban_get_nationalchecksum_part($iban) {
 return _iban_get_bban_part_by_offsets($iban,'checksum');
}

# Get a part of the BBAN of an IBAN by its offsets in the registry
#  $part  'bankid', 'branchid' or 'checksum'
#  (Returns '' when the country does not have this part)
function _iban_get_bban_part_by_offsets($iban,$part) {
 $iban = iban_to_machine_format($iban);
 $offsets = _iban_country_get_bban_part_offsets(substr($iban,0,2),$part);
 if($offsets === false) { return ''; }
 $bban = substr($iban,4);
 return substr($bban,$offsets[0],$offsets[1]-$offsets[0]+1);
}

# Get the start and stop offset of a BBAN part of an IBAN country
#  $part  'bankid', 'branchid' or 'checksum'
#  (Returns false when the country does not have this part)
function _iban_country_get_bban_part_offsets($country,$part) {
 $start = _iban_country_get_info($country,'bban_'.$part.'_start_offset');
 $stop = _iban_country_get_info($country,'bban_'.$part.'_stop_offset');
 if((string)$start === '' || (string)$stop === '') { return false; }
 return array($start,$stop);
}

# Get the name of an IBAN country
function iban_country_get_country_name($iban_country) {
 return _iban_country_get_info($iban_country,'country_name');
}

# Get the domestic example for an IBAN country
function iban_country_get_domestic_example($iban_country) {
 return _iban_country_get_info($iban_country,'domestic_example');
}

# Get the BBAN example for an IBAN country
function iban_country_get_bban_example($iban_country) {
 return _iban_country_get_info($iban_country,'bban_example');
}

# Get the BBAN format (in SWIFT format) for an IBAN country
function iban_country_get_bban_format_swift($iban_country) {
 return _iban_country_get_info($iban_country,'bban_format_swift');
}

# Get the BBAN format (as a regular expression) for an IBAN country
function iban_country_get_bban_format_regex($iban_country) {
 return _iban_country_get_info($iban_country,'bban_format_regex');
}

# Get the BBAN length for an IBAN country
function iban_country_get_bban_length($iban_country) {
 return _iban_country_get_info($iban_country,'bban_length');
}

# Get the IBAN example for an IBAN country
function iban_country_get_iban_example($iban_country) {
 return _iban_country_get_info($iban_country,'iban_example');
}

# Get the IBAN format (in SWIFT format) for an IBAN country
function iban_country_get_iban_format_swift($iban_country) {
 return _iban_country_get_info($iban_country,'iban_format_swift');
}

# Get the IBAN format (as a regular expression) for an IBAN country
function iban_country_get_iban_format_regex($iban_country) {
 return _iban_country_get_info($iban_country,'iban_format_regex');
}

# Get the IBAN length for an IBAN country
function iban_country_get_iban_length($iban_country) {
 return _iban_country_get_info($iban_country,'iban_length');
}

# Get the BBAN Bank ID start offset for an IBAN country
function iban_country_get_bankid_start_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_bankid_start_offset');
}

# Get the BBAN Bank ID stop offset for an IBAN country
function iban_country_get_bankid_stop_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_bankid_stop_offset');
}

# Get the BBAN Branch ID start offset for an IBAN country
function iban_country_get_branchid_start_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_branchid_start_offset');
}

# Get the BBAN Branch ID stop offset for an IBAN country
function iban_country_get_branchid_stop_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_branchid_stop_offset');
}

# Get the BBAN (national) checksum start offset for an IBAN country
#  Returns '' when (often) not present)
function iban_country_get_nationalchecksum_start_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_checksum_start_offset');
}

# Get the BBAN (national) checksum stop offset for an IBAN country
#  Returns '' when (often) not present)
function iban_country_get_nationalchecksum_stop_offset($iban_country) {
 return _iban_country_get_info($iban_country,'bban_checksum_stop_offset');
}

# Get the registry edition for an IBAN country
function iban_country_get_registry_edition($iban_country) {
 return _iban_country_get_info($iban_country,'registry_edition');
}

# Is the IBAN country one official issued by SWIFT?
function iban_country_get_country_swift_official($iban_country) {
 return _iban_country_get_info($iban_country,'country_swift_official');
}

# Is the IBAN country a SEPA member?
function iban_country_is_sepa($iban_country) {
 return _iban_country_get_info($iban_country,'country_sepa');
}

# Get the IANA code of an IBAN country
function iban_country_get_iana($iban_country) {
 return _iban_country_get_info($iban_country,'country_iana');
}

# Get the ISO3166-1 alpha-2 code of an IBAN country
function iban_country_get_iso3166($iban_country) {
 return _iban_country_get_info($iban_country,'country_iso3166');
}

# Get the parent registrar IBAN country of an IBAN country
function iban_country_get_parent_registrar($iban_country) {
 return _iban_country_get_info($iban_country,'parent_registrar');
}

# Get the official currency of an IBAN country as an ISO4217 alpha code
# (Note: Returns '' if there is no official currency, eg. for AA (IIBAN))
function iban_country_get_currency_iso4217($iban_country) {
 return _iban_country_get_info($iban_country,'currency_iso4217');
}

# Get the URL of an IBAN country's central bank
# (Note: Returns '' if there is no central bank. Also, note that
#        sometimes multiple countries share one central bank)
function iban_country_get_central_bank_url($iban_country) {
 $result = _iban_country_get_info($iban_country,'central_bank_url');
 if((string)$result !== '') { $result = 'http://' . $result . '/'; }
 return $result;
}

# Get the name of an IBAN country's central bank
# (Note: Returns '' if there is no central bank. Also, note that
#        sometimes multiple countries share one central bank)
function iban_country_get_central_bank_name($iban_country) {
 return _iban_country_get_info($iban_country,'central_bank_name');
}

# Get the list of all IBAN countries
function iban_countries() {
 _iban_load_registry();
 global $_iban_registry;
 return array_keys($_iban_registry);
}

# Get the membership of an IBAN country
# (Note: Possible Values eu_member, efta_member, other_member, non_member)
function iban_country_get_membership($iban_country) {
 return _iban_country_get_info($iban_country,'membership');
}

# Get the membership of an IBAN country
# (Note: Possible Values eu_member, efta_member, other_member, non_member)
function iban_country_get_is_eu_member($iban_country) {
 return (iban_country_get_membership($iban_country) === 'eu_member');
}

# Given an incorrect IBAN, return an array of zero or more checksum-valid
# suggestions for what the user might have meant, based upon common
# mistranscriptions.
#  IDEAS:
#   - length correction via adding/removing leading zeros from any single component
#   - overlength correction via dropping final digit(s)
#   - national checksum algorithm checks (apply same testing methodology, abstract to separate function)
#   - length correction by removing double digits (xxyzabxybaaz = change aa to a, or xx to x)
#   - validate bank codes
#   - utilize format knowledge with regards to alphanumeric applicability in that offset in that national BBAN format
#   - turkish TL/TK thing
#   - norway NO gets dropped due to mis-identification with "No." for number (ie. if no country code try prepending NO)
function iban_mistranscription_suggestions($incorrect_iban) {
 
 # remove funky characters
 $incorrect_iban = iban_to_machine_format($incorrect_iban);
 
 # abort on ridiculous length input (but be liberal)
 $length = strlen($incorrect_iban);
 if($length<5 || $length>34) { return array('(supplied iban length insane)'); }

 # abort if mistranscriptions data is unable to load
 if(!_iban_load_mistranscriptions()) { return array('(failed to load mistranscriptions)'); }

 # init
 global $_iban_mistranscriptions;
 $suggestions = array();

 # we have a string of approximately IBAN-like length.
 # ... now let's make suggestions.
 $numbers = array('0','1','2','3','4','5','6','7','8','9');
 for($i=0;$i<$length;$i++) {
  # get the character at this position
  $character = $incorrect_iban[$i];
  # for each known transcription error resulting in this character
  foreach($_iban_mistranscriptions[$character] as $possible_origin) {
   # if we're:
   #  - in the first 2 characters (country) and the possible replacement
   #    is a letter
   #  - in the 3rd or 4th characters (checksum) and the possible
   #    replacement is a number
   #  - later in the string
   if($i>3 || ($i<2 && !in_array($possible_origin,$numbers,true)) || ($i>=2 && in_array($possible_origin,$numbers,true))) {
    # construct a possible IBAN using this possible origin for the
    # mistranscribed character, replaced at this position only
    $possible_iban = substr($incorrect_iban,0,$i) . $possible_origin .  substr($incorrect_iban,$i+1);
    # if the checksum passes, return it as a possibility (the IBAN is already in machine format)
    if(verify_iban($possible_iban,true)) {
     $suggestions[] = $possible_iban;
    }
   }
  }
 }

 # now we check for the type of mistransposition case where all of
 # the characters of a certain type within a string were mistransposed.
 #  - first generate a character frequency table
 $char_freqs = array_count_values(str_split($incorrect_iban));
 #  - now, for each of the characters in the string...
 foreach($char_freqs as $char=>$freq) {
  # if the character occurs more than once
  if($freq>1) {
   # check the 'all occurrences of <char> were mistranscribed' case
   foreach($_iban_mistranscriptions[$char] as $possible_origin) {
    $possible_iban = str_replace($char,$possible_origin,$incorrect_iban);
    if(verify_iban($possible_iban,true)) {
     $suggestions[] = $possible_iban;
    }
   }
  }
 }

 return $suggestions;
}


##### internal use functions - safe to ignore ######

# Load the IBAN registry from disk.
global $_iban_registry;
$_iban_registry = array();
function _iban_load_registry() {
 global $_iban_registry;
 # only try to read the file once: a missing registry.txt would otherwise be retried (with a warning) on every call
 static $failed = false;
 if($failed) { return; }
 # if the registry is not yet loaded, or has been corrupted, reload
 if(!is_array($_iban_registry) || count($_iban_registry)<1) {
  $data = file_get_contents(__DIR__ . '/registry.txt');
  if($data === false) {
   $failed = true;
   $_iban_registry = array();
   return;
  }
  # the fields of registry.txt, in file order
  $keys = array('country','country_name','domestic_example','bban_example','bban_format_swift','bban_format_regex','bban_length','iban_example','iban_format_swift','iban_format_regex','iban_length','bban_bankid_start_offset','bban_bankid_stop_offset','bban_branchid_start_offset','bban_branchid_stop_offset','registry_edition','country_sepa','country_swift_official','bban_checksum_start_offset','bban_checksum_stop_offset','country_iana','country_iso3166','parent_registrar','currency_iso4217','central_bank_url','central_bank_name','membership');
  $lines = explode("\n",$data);
  array_shift($lines); # drop leading description line
  # loop through lines
  foreach($lines as $line) {
   $fields = explode('|',$line);
   # skip empty or malformed lines (this also avoids the PHP warnings of issue #69)
   if(count($fields) === 27) {
    $_iban_registry[$fields[0]] = array_combine($keys,$fields);
   }
  }
 }
}

# Get information from the IBAN registry by example IBAN / code combination
function _iban_get_info($iban,$code) {
 $country = iban_get_country_part($iban);
 return _iban_country_get_info($country,$code);
}

# Get information from the IBAN registry by country / code combination
function _iban_country_get_info($country,$code) {
 if(is_null($country) || is_null($code)) { return false; }
 global $_iban_registry;
 if(empty($_iban_registry)) { _iban_load_registry(); }
 # Internal calls already pass an upper case country and a lower case code,
 # so only convert the case when the direct lookup fails (isset is safe: values are never null)
 if(!isset($_iban_registry[$country][$code])) {
  $country = strtoupper($country);
  $code = strtolower($code);
  if(!isset($_iban_registry[$country][$code])) { return false; }
 }
 return $_iban_registry[$country][$code];
}

# Load common mistranscriptions from disk.
function _iban_load_mistranscriptions() {
 global $_iban_mistranscriptions;
 # do not reload if already present
 if(is_array($_iban_mistranscriptions) && count($_iban_mistranscriptions) === 36) { return true; }
 $_iban_mistranscriptions = array();
 $file = dirname(__FILE__) . '/mistranscriptions.txt';
 if(!file_exists($file) || !is_readable($file)) { return false; }
 $data = file_get_contents($file);
 $lines = explode("\n",$data);
 foreach($lines as $line) {
  # match lines with ' c-<x> = <something>' where x is a word-like character
  if(preg_match('/^ *c-(\w) = (.*?)$/',$line,$matches)) {
   # normalize the character to upper case
   $character = strtoupper($matches[1]);
   # break the possible origins list at '/', strip quotes & spaces
   $chars = explode(' ',str_replace('"','',preg_replace('/ *?\/ *?/','',$matches[2])));
   # assign as possible mistranscriptions for that character
   $_iban_mistranscriptions[$character] = $chars;
  }
 }
 return true;
}

# Find the correct national checksum for an IBAN
#  (Returns the correct national checksum as a string, or '' if unimplemented for this IBAN's country)
#  (NOTE: only works for some countries)
function iban_find_nationalchecksum($iban) {
 return _iban_nationalchecksum_implementation($iban,'find');
}

# Verify the correct national checksum for an IBAN
#  (Returns true or false, or '' if unimplemented for this IBAN's country)
#  (NOTE: only works for some countries)
function iban_verify_nationalchecksum($iban) {
 return _iban_nationalchecksum_implementation($iban,'verify');
}

# Verify the correct national checksum for an IBAN
#  (Returns the (possibly) corrected IBAN, or '' if unimplemented for this IBAN's country)
#  (NOTE: only works for some countries)
function iban_set_nationalchecksum($iban) {
 $result = _iban_nationalchecksum_implementation($iban,'set');
 if($result !== '') {
  $result = iban_set_checksum($result); # recalculate IBAN-level checksum
 }
 return $result;
}

# Internal function to overwrite the national checksum portion of an IBAN
function _iban_nationalchecksum_set($iban,$nationalchecksum) {
 $iban = iban_to_machine_format($iban);
 $offsets = _iban_country_get_bban_part_offsets(substr($iban,0,2),'checksum');
 if($offsets === false) { return ''; }
 # replace the national checksum part of the BBAN (which starts after the country code and the IBAN checksum)
 return substr_replace($iban,$nationalchecksum,4+$offsets[0],$offsets[1]-$offsets[0]+1);
}

# Currently unused but may be useful for Norway. 
# ISO7064 MOD11-2
# Adapted from https://gist.github.com/andreCatita/5714353 by Andrew Catita
function _iso7064_mod112_catita($input) {
 $p = 0;
 for ($i = 0; $i < strlen($input); $i++) {
  $c = $input[$i];
  $p = 2 * ($p + $c);
 }
 $p %= 11;
 $result = (12 - $p) % 11;
 if($result === 10) { $result = 'X'; }
 return $result;
}

# Currently unused but may be useful for Norway. 
# ISO 7064:1983.MOD 11-2
# by goseaside@sina.com
function _iso7064_mod112_goseaside($vString) {
 $sigma = 0;
 $wi = array(1, 2, 4, 8, 5, 10, 9, 7, 3, 6);
 $hash_map = array('1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2');
 $i_size = strlen($vString);
 $bModify = '?' == substr($vString, -1);
 $i_size1 = $bModify ? $i_size : $i_size + 1;
 for ($i = 1; $i <= $i_size; $i++) {
  if($bModify && $i == $i_size) { break; } # the trailing ? is not a digit
  $i1 = $vString[$i - 1] * 1;
  $w1 = $wi[($i_size1 - $i) % 10];
  $sigma += ($i1 * $w1) % 11; 
 }
 if($bModify) return str_replace('?', $hash_map[($sigma % 11)], $vString);
 else return $hash_map[($sigma % 11)];
}

# ISO7064 MOD97-10 (Bosnia, etc.)
# (Credit: Adapted from https://github.com/stvkoch/ISO7064-Mod-97-10/blob/master/ISO7064Mod97_10.php)
function _iso7064_mod97_10($str) {
 $ai=1;
 $ch = ord($str[strlen($str)-1]) - 48;
 if($ch < 0 || $ch > 9) return false;
 $check=$ch;
 for($i=strlen($str)-2;$i>=0;$i--) {
  $ch = ord($str[$i]) - 48;
  if ($ch < 0 || $ch > 9) return false;
  $ai=($ai*10)%97;
  $check+= ($ai * ((int)$ch));
 }
 return (98-($check%97));
}

# Implement the national checksum for an Albania (AL) IBAN
#  The 8th digit of the BBAN is a MOD 10 check digit over the bank and branch code
#  (weights 9,7,3,1,9,7,3): (10 - (sum mod 10)) mod 10
#  (Source: Bank of Albania, Regulation no. 42 of 16.07.2008 and Regulation no. 26 of 04.05.2022)
function _iban_nationalchecksum_implementation_al($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $weights = array(9,7,3,1,9,7,3);
 $sum = 0;
 for($i=0;$i<7;$i++) {
  $sum += $bban[$i] * $weights[$i];
 }
 $expected_nationalchecksum = (string)((10 - ($sum % 10)) % 10);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum for a Belgium (BE) IBAN
#  (Credit: @gaetan-be, fixed by @Olympic1)
function _iban_nationalchecksum_implementation_be($iban,$mode) {
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $bban = iban_get_bban_part($iban);
 $bban_less_checksum = substr($bban, 0, -strlen($nationalchecksum));
 $expected_nationalchecksum = iban_mod97_10_checksum($bban_less_checksum);
 # a remainder of 0 is written as 97
 if($expected_nationalchecksum === 0) { $expected_nationalchecksum = 97; }
 # always two digits, keeping any leading zero
 $expected_nationalchecksum = str_pad($expected_nationalchecksum,2,'0',STR_PAD_LEFT);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# MOD11 helper function for the Spanish (ES) IBAN national checksum implementation
#  (Credit: @dem3trio, code lifted from Spanish Wikipedia at https://es.wikipedia.org/wiki/C%C3%B3digo_cuenta_cliente)
function _iban_nationalchecksum_implementation_es_mod11_helper($numero) {
 if(strlen($numero)!==10) return "?";
 $cifras = Array(1,2,4,8,5,10,9,7,3,6);
 $chequeo=0;
 for($i=0; $i<10; $i++) {
  $chequeo += substr($numero,$i,1) * $cifras[$i];
 }
 $chequeo = 11 - ($chequeo % 11);
 if ($chequeo === 11) $chequeo = 0;
 if ($chequeo === 10) $chequeo = 1;
 return $chequeo;
}

# Implement the national checksum for an Algeria (DZ) IBAN
#  The RIB key is calculated like the French RIB key, but over the branch code
#  and the account number only (without the bank code):
#  97 - mod97( branch . account . '00' )
#  (Source: Bank of Algeria, Instruction n°06-2004, which replaces Instruction n°62-94)
function _iban_nationalchecksum_implementation_dz($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 $bban = iban_get_bban_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # branch code (5 digits) and account number (10 digits), without the bank code and the key
 $branch_and_account = substr($bban,3,15);
 $expected_nationalchecksum = 97 - iban_mod97_10_checksum($branch_and_account . '00');
 $expected_nationalchecksum = str_pad($expected_nationalchecksum, 2, '0', STR_PAD_LEFT);
 if($mode=='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode=='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode=='verify') {
  return ($nationalchecksum == $expected_nationalchecksum);
 }
}

# Implement the national checksum for a Spanish (ES) IBAN
#  (Credit: @dem3trio, adapted from code on Spanish Wikipedia at https://es.wikipedia.org/wiki/C%C3%B3digo_cuenta_cliente)
function _iban_nationalchecksum_implementation_es($iban,$mode) {
 # extract appropriate substrings
 $bankprefix = iban_get_bank_part($iban) . iban_get_branch_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $account = iban_get_account_part($iban);
 $account_less_checksum = substr($account,2);
 # first we calculate the initial checksum digit, which is MOD11 of the bank prefix with '00' prepended
 $expected_nationalchecksum  = _iban_nationalchecksum_implementation_es_mod11_helper("00".$bankprefix);
 # then we append the second digit, which is MOD11 of the account
 $expected_nationalchecksum .= _iban_nationalchecksum_implementation_es_mod11_helper($account_less_checksum);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Helper function for the France (FR) BBAN national checksum implementation
#  (Credit: @gaetan-be)
function _iban_nationalchecksum_implementation_fr_letters2numbers_helper($bban) {
 # only digits and letters can be converted
 if(!preg_match('/^[0-9A-Za-z]*$/',$bban)) { return null; }
 # A-I => 1-9, J-R => 1-9, S-Z => 2-9
 return strtr(strtoupper($bban),'ABCDEFGHIJKLMNOPQRSTUVWXYZ','12345678912345678923456789');
}

# Implement the national checksum for an Estonia (EE) IBAN
#  The last digit of the domestic account number is a check digit, method 7-3-1
#  from the right: (10 - (sum mod 10)) mod 10
#  (Source: Eesti Pangaliit, "Siseriiklik kontonumber"; ECBS TR201 v3.23, chapter Estonia)
function _iban_nationalchecksum_implementation_ee($iban,$mode) {
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # the account number without its check digit, read from the right
 $account = strrev(substr(iban_get_account_part($iban),0,-1));
 $weights = array(7,3,1);
 $sum = 0;
 for($i=0;$i<strlen($account);$i++) {
  $sum += $account[$i] * $weights[$i % 3];
 }
 $expected_nationalchecksum = (string)((10 - ($sum % 10)) % 10);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# NOTE: Worryingly at least one domestic number found within CF online is
#       not passing national checksum support. Perhaps banks do not issue
#       with correct RIB (French-style national checksum) despite using
#       the legacy format? Perhaps this is a mistranscribed number?
#        http://www.radiomariacentrafrique.org/virement-bancaire.aspx
#	  ie. CF19 20001 00001 01401832401 40
#	The following two numbers work:
#        http://fondationvoixducoeur.net/fr/pour-contribuer.html
#	  ie. CF4220002002003712551080145 and CF4220001004113717538890110
#       Since in the latter case the bank is the same as the former and
#       the French structure, terminology and 2/3 correct is a fairly high
#       correlation, we are going to assume that the first error is theirs.
#
# Implement the national checksum for a Central African Republic (CF) IBAN
function _iban_nationalchecksum_implementation_cf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Cameroon (CM) IBAN
#  Cameroon uses the French RIB key, like the other CEMAC countries
#  (NOTE: No official BEAC specification published; verified on bank issued RIBs)
function _iban_nationalchecksum_implementation_cm($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Chad (TD) IBAN
function _iban_nationalchecksum_implementation_td($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Comoros (KM) IBAN
function _iban_nationalchecksum_implementation_km($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Costa Rica (CR) IBAN
#  The BBAN is a fixed '0' followed by the 17 digit 'Cuenta Cliente'. Its last digit is
#  a check digit: the first 16 digits multiplied by the weights 1..9,1..7, modulo 11,
#  where a remainder of 10 gives check digit 1.
#  (Source: BCCR, "Estándar físico - Compensación y Liquidación de Cheques", 2017)
function _iban_nationalchecksum_implementation_cr($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $weights = array(1,2,3,4,5,6,7,8,9,1,2,3,4,5,6,7);
 $sum = 0;
 for($i=0;$i<16;$i++) {
  $sum += $bban[$i+1] * $weights[$i];
 }
 $expected_nationalchecksum = $sum % 11;
 $expected_nationalchecksum = (string)(($expected_nationalchecksum === 10) ? 1 : $expected_nationalchecksum);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum for a Congo (CG) IBAN
function _iban_nationalchecksum_implementation_cg($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Djibouti (DJ) IBAN
function _iban_nationalchecksum_implementation_dj($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for an Equitorial Guinea (GQ) IBAN
function _iban_nationalchecksum_implementation_gq($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Gabon (GA) IBAN
function _iban_nationalchecksum_implementation_ga($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Burundi (BI) IBAN
#  The RIB key is calculated like the French RIB key
#  (NOTE: No official BRB text found; verified with the SWIFT IBAN registry example)
function _iban_nationalchecksum_implementation_bi($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Madagascar (MG) IBAN
#  The RIB key is calculated like the French RIB key
#  (NOTE: No official BFM text found; verified on published Malagasy IBANs)
function _iban_nationalchecksum_implementation_mg($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Mauritania (MR) IBAN
#  The RIB key is calculated like the French RIB key
#  (NOTE: No official BCM text found; verified with the SWIFT IBAN registry example)
function _iban_nationalchecksum_implementation_mr($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Morocco (MA) IBAN
#  The 24 digit RIB (bank code, city code, account number, key) uses the French RIB key
#  (NOTE: No official Bank Al-Maghrib text found; verified on published Moroccan IBANs)
function _iban_nationalchecksum_implementation_ma($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Tunisia (TN) IBAN
#  The 20 digit RIB (bank code, branch code, account number, key) uses the French RIB key
#  (Source: ECBS TR201 v3.23, chapter Tunisia)
function _iban_nationalchecksum_implementation_tn($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for the French overseas departments and territories
#  They use French bank account numbers (RIB) with the French RIB key
# GF (French Guiana)
function _iban_nationalchecksum_implementation_gf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# GP (Guadeloupe)
function _iban_nationalchecksum_implementation_gp($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# MQ (Martinique)
function _iban_nationalchecksum_implementation_mq($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# YT (Mayotte)
function _iban_nationalchecksum_implementation_yt($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# RE (Réunion)
function _iban_nationalchecksum_implementation_re($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# BL (Saint Barthélemy)
function _iban_nationalchecksum_implementation_bl($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# MF (Saint Martin (French part))
function _iban_nationalchecksum_implementation_mf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# PM (Saint Pierre and Miquelon)
function _iban_nationalchecksum_implementation_pm($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# TF (French Southern Territories)
function _iban_nationalchecksum_implementation_tf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# NC (New Caledonia)
function _iban_nationalchecksum_implementation_nc($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# PF (French Polynesia)
function _iban_nationalchecksum_implementation_pf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}
# WF (Wallis and Futuna)
function _iban_nationalchecksum_implementation_wf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Monaco (MC) IBAN
#  (Credit: @gaetan-be)
function _iban_nationalchecksum_implementation_mc($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a France (FR) IBAN
#  (Credit: @gaetan-be, http://www.credit-card.be/BankAccount/ValidationRules.htm#FR_Validation and 
#           https://docs.oracle.com/cd/E18727_01/doc.121/e13483/T359831T498954.htm)
function _iban_nationalchecksum_implementation_fr($iban,$mode) {
 # first, extract the BBAN
 $bban = iban_get_bban_part($iban);
 # convert to numeric form
 $bban_numeric_form = _iban_nationalchecksum_implementation_fr_letters2numbers_helper($bban);
 # if the result was null, something is horribly wrong
 if(is_null($bban_numeric_form)) { return ''; }
 # actual implementation: 97 - mod97( bank code "Code banque" . branch code "Code guichet" . account number "Numéro de compte" . '00' )
 #  The account number has 11 characters in France and 12 digits in UEMOA countries.
 #  With 11 characters this is the usual 97 - mod97( (89 x bank) + (15 x branch) + (3 x account) ).
 $expected_nationalchecksum = 97 - iban_mod97_10_checksum(substr($bban_numeric_form,0,-2) . '00');
 $expected_nationalchecksum = str_pad($expected_nationalchecksum, 2, '0', STR_PAD_LEFT);
 # return
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return (iban_get_nationalchecksum_part($iban) == $expected_nationalchecksum);
 }
}

# Implement the national checksum for a Russia (RU) IBAN
#  The BBAN is the 9 digit BIK followed by the 20 digit account number. The 9th digit of the
#  account number is a control key: the last 3 digits of the BIK followed by the account number,
#  multiplied by the weights 7,1,3 (repeated), must give a sum that is divisible by 10.
#  For a cash settlement centre (BIK ending in '000') '0' + digits 5-6 of the BIK are used instead.
#  (Source: Bank of Russia, "Порядок расчета контрольного ключа в номере лицевого счета", 08.09.1997 N 515)
function _iban_nationalchecksum_implementation_ru($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $bik = substr($bban,0,9);
 $account = substr($bban,9,20);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # the control key is only defined for numeric account numbers
 if(!preg_match('/^\d{20}$/',$account)) { return ''; }
 $prefix = (substr($bik,6,3) === '000') ? '0' . substr($bik,4,2) : substr($bik,6,3);
 # calculate with a 0 in place of the control key
 $number = $prefix . substr($account,0,8) . '0' . substr($account,9);
 $weights = array(7,1,3);
 $sum = 0;
 for($i=0;$i<strlen($number);$i++) {
  $sum += ($number[$i] * $weights[$i % 3]) % 10;
 }
 $expected_nationalchecksum = (string)((($sum % 10) * 3) % 10);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum for a Benin (BJ) IBAN
function _iban_nationalchecksum_implementation_bj($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Burkina Faso (BF) IBAN
function _iban_nationalchecksum_implementation_bf($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Côte d'Ivoire (CI) IBAN
function _iban_nationalchecksum_implementation_ci($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Guinea-Bissau (GW) IBAN
function _iban_nationalchecksum_implementation_gw($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Mali (ML) IBAN
function _iban_nationalchecksum_implementation_ml($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Niger (NE) IBAN
function _iban_nationalchecksum_implementation_ne($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Senegal (SN) IBAN
function _iban_nationalchecksum_implementation_sn($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Togo (TG) IBAN
function _iban_nationalchecksum_implementation_tg($iban,$mode) {
 return _iban_nationalchecksum_implementation_fr($iban,$mode);
}

# Implement the national checksum for a Norway (NO) IBAN
#  (NOTE: Built from description at https://docs.oracle.com/cd/E18727_01/doc.121/e13483/T359831T498954.htm, not well tested)
function _iban_nationalchecksum_implementation_no($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 # first, extract the BBAN
 $bban = iban_get_bban_part($iban);
 # then, the account
 $account = iban_get_account_part($iban);
 # existing checksum
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # bban less checksum
 $bban_less_checksum = substr($bban,0,strlen($bban)-strlen($nationalchecksum));
 # factor table
 $factors = array(5,4,3,2,7,6,5,4,3,2);
 # calculate checksum
 $total = 0;
 for($i=0;$i<10;$i++) {
  $total += $bban_less_checksum[$i] * $factors[$i];
 }
 $total += $nationalchecksum;
 # mod11
 $remainder = $total % 11;
 # to find the correct check digit, we add the remainder to the current check digit,
 #  mod10 (ie. rounding at 10, such that 10 = 0, 11 = 1, etc.)
 $calculated_checksum = ($nationalchecksum + $remainder)%10;
 if($mode == 'find') {
  if($remainder == 0) { return $nationalchecksum; }
  else {
   return $calculated_checksum;
  }
 }
 elseif($mode == 'set') {
  return _iban_nationalchecksum_set($iban,$calculated_checksum);
 }
 elseif($mode == 'verify') {
  if($remainder == 0) { return true; }
  return false;
 }
}

# ISO/IEC 7064, MOD 11-2
# @param $input string Must contain only characters ('0123456789').
# @output A 1 character string containing '0123456789X',
#         or '' (empty string) on failure due to bad input.
# (Credit: php-iso7064 @ https://github.com/globalcitizen/php-iso7064)
function _iso7064_mod11_2($input) {
 $input = strtoupper($input); # normalize
 if(!preg_match('/^[0123456789]+$/',$input)) { return ''; } # bad input
 $modulus       = 11;
 $radix         = 2;
 $output_values = '0123456789X';
 $p             = 0;
 for($i=0; $i<strlen($input); $i++) {
  $val = strpos($output_values,substr($input,$i,1));
  if($val < 0) { return ''; } # illegal character encountered
  $p = (($p + $val) * $radix) % $modulus;
 }
 $checksum = ($modulus - $p + 1) % $modulus;
 return substr($output_values,$checksum,1);
}

# Implement the national checksum systems based on ISO7064 MOD11-2 Algorithm
function _iban_nationalchecksum_implementation_iso7064_mod11_2($iban,$mode,$drop_at_front=0,$drop_at_end=1) {
 # first, extract the BBAN
 $bban = iban_get_bban_part($iban);
 # get the current and computed checksum
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # drop characters from the front and end of the BBAN as requested
 $bban_less_checksum = substr($bban,$drop_at_front,strlen($bban)-$drop_at_end);
 # calculate expected checksum
 $expected_nationalchecksum = _iso7064_mod11_2($bban_less_checksum);
 # return
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum systems based on Damm Algorithm
function _iban_nationalchecksum_implementation_damm($iban,$mode) {
 # first, extract the BBAN
 $bban = iban_get_bban_part($iban);
 # get the current and computed checksum
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # drop trailing checksum characters
 $bban_less_checksum = substr($bban,0,strlen($bban)-strlen($nationalchecksum));
 # calculate expected checksum
 $expected_nationalchecksum = (string)_damm($bban_less_checksum);
 # return
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum systems based on Verhoeff Algorithm
function _iban_nationalchecksum_implementation_verhoeff($iban,$mode,$strip_length_end,$strip_length_front=0) {
 # first, extract the BBAN
 $bban = iban_get_bban_part($iban);
 # if necessary, drop this many leading characters
 $bban = substr($bban,$strip_length_front);
 # drop the trailing checksum digit
 $bban_less_checksum = substr($bban,0,strlen($bban)-$strip_length_end);
 # get the current and computed checksum
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $expected_nationalchecksum = (string)_verhoeff($bban_less_checksum);
 # return
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# ISO/IEC 7064, MOD 97-10
# @param $input string Must contain only characters ('0123456789').
# @output A 2 character string containing '0123456789',
#         or '' (empty string) on failure due to bad input.
# (Credit: php-iso7064 @ https://github.com/globalcitizen/php-iso7064)
function _iso7064_mod97_10_generated($input) {
 $input = strtoupper($input); # normalize
 if(!preg_match('/^[0123456789]+$/',$input)) { return ''; } # bad input
 $modulus       = 97;
 $radix         = 10;
 $output_values = '0123456789';
 $p             = 0;
 for($i=0; $i<strlen($input); $i++) {
  $val = strpos($output_values,substr($input,$i,1));
  if($val < 0) { return ''; } # illegal character encountered
  $p = (($p + $val) * $radix) % $modulus;
 }
$p = ($p*$radix) % $modulus;
 # the check is 98 - p, from 02 to 98 (do not wrap 97 and 98 to 00 and 01)
 $checksum = $modulus - $p + 1;
 $second = $checksum % $radix;
 $first = ($checksum - $second) / $radix;
 return substr($output_values,$first,1) . substr($output_values,$second,1);
}

# Implement the national checksum for a Croatia (HR) IBAN
#  The BBAN is a 7 digit bank code followed by a 10 digit account number. The last digit
#  of both is an ISO 7064 MOD 11,10 check digit.
#  'find' returns both check digits as '<bank code> and <account number>'.
#  (Source: HNB, Odluka o konstrukciji i upotrebi IBAN, Narodne novine 162/2004)
function _iban_nationalchecksum_implementation_hr($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $expected_bank_checkdigit = _iso7064_mod11_10(substr($bban,0,6));
 $expected_account_checkdigit = _iso7064_mod11_10(substr($bban,7,9));
 if($mode==='find') {
  return $expected_bank_checkdigit . ' and ' . $expected_account_checkdigit;
 }
 elseif($mode==='set') {
  $bban[6] = $expected_bank_checkdigit;
  $bban[16] = $expected_account_checkdigit;
  return substr($iban,0,4) . $bban;
 }
 elseif($mode==='verify') {
  return ($bban[6] === $expected_bank_checkdigit && $bban[16] === $expected_account_checkdigit);
 }
}

# ISO 7064 MOD 11,10 check digit (hybrid system, used in Croatia)
#  Returns a 1 character string '0'-'9'.
function _iso7064_mod11_10($input) {
 $p = 10;
 for($i=0;$i<strlen($input);$i++) {
  $p = ($p + $input[$i]) % 10;
  if($p === 0) { $p = 10; }
  $p = ($p * 2) % 11;
 }
 return (string)((11 - $p) % 10);
}

# Implement the national checksum for an Montenegro (ME) IBAN
#  (NOTE: Reverse engineered)
function _iban_nationalchecksum_implementation_me($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Hungary (HU) IBAN
#  The BBAN is a 3 digit bank code, a 4 digit branch code, a check digit, a 15 digit
#  account number and a second check digit. Both check digits are MOD 10 with the
#  weights 9,7,3,1 (repeated): over the bank and branch code, and over the account number.
#  'find' returns both check digits as '<bank and branch> and <account number>'.
#  (Source: MNB rendelet 35/2017. (XII. 14.); ECBS TR201 v3.23, chapter Hungary)
function _iban_nationalchecksum_implementation_hu($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $expected_bank_checkdigit = _iban_nationalchecksum_implementation_hu_helper(substr($bban,0,7));
 $expected_account_checkdigit = _iban_nationalchecksum_implementation_hu_helper(substr($bban,8,15));
 if($mode==='find') {
  return $expected_bank_checkdigit . ' and ' . $expected_account_checkdigit;
 }
 elseif($mode==='set') {
  $bban[7] = $expected_bank_checkdigit;
  $bban[23] = $expected_account_checkdigit;
  return substr($iban,0,4) . $bban;
 }
 elseif($mode==='verify') {
  return ($bban[7] === $expected_bank_checkdigit && $bban[23] === $expected_account_checkdigit);
 }
}

# Calculate a Hungarian MOD 10 check digit (weights 9,7,3,1 repeated)
function _iban_nationalchecksum_implementation_hu_helper($digits) {
 $weights = array(9,7,3,1);
 $sum = 0;
 for($i=0;$i<strlen($digits);$i++) {
  $sum += $digits[$i] * $weights[$i % 4];
 }
 return (string)((10 - ($sum % 10)) % 10);
}

# Implement the national checksum for an Macedonia (MK) IBAN
#  (NOTE: Reverse engineered)
function _iban_nationalchecksum_implementation_mk($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for an Netherlands (NL) IBAN
#  This applies to most banks, but not to 'INGB', therefore we
#  treat it specially here.
#  (Original code: Validate_NL PEAR class, since extended)
function _iban_nationalchecksum_implementation_nl($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 $bank = iban_get_bank_part($iban);
 if(strtoupper($bank) == 'INGB') {
  return '';
 }
 $account = iban_get_account_part($iban);
 $checksum = 0;
 for ($i = 0; $i < 10; $i++) {
  $checksum += ((int)$account[$i] * (10 - $i));
 }
 $remainder = $checksum % 11;
 if($mode=='verify') {
  return ($remainder==0); # we return the result of mod11, if 0 it's good
 }
 elseif($mode=='set') {
  if($remainder==0) {
   return $iban; # we return as expected if the checksum is ok
  }
  return ''; # we return unimplemented if the checksum is bad
 }
 elseif($mode=='find') {
  return ''; # does not make sense for this 0-digit checksum
 }
}

# Implement the national checksum for an Portugal (PT) IBAN
#  (NOTE: Reverse engineered)
function _iban_nationalchecksum_implementation_pt($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $bban = iban_get_bban_part($iban);
 $bban_less_checksum = substr($bban,0,strlen($bban)-2);
 $expected_nationalchecksum = _iso7064_mod97_10_generated($bban_less_checksum);
 if($mode=='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode=='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode=='verify') {
  return ($nationalchecksum == $expected_nationalchecksum);
 }
}

# Implement the national checksum for an Serbia (RS) IBAN
#  (NOTE: Reverse engineered)
function _iban_nationalchecksum_implementation_rs($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for an Slovenia (SI) IBAN
#  (NOTE: Reverse engineered)
function _iban_nationalchecksum_implementation_si($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Czech Republic (CZ) IBAN
#  The account number is a 6 digit prefix followed by a 10 digit base number.
#  Both parts end with a MOD 11 check digit: the weighted sum (weights 10,5,8,4,2,1
#  for the prefix, 6,3,7,9,10,5,8,4,2,1 for the base number) must be divisible by 11.
#  A part that would need check digit 10 is invalid, and the base number must contain
#  at least two non-zero digits.
#  'find' returns both check digits as '<prefix> and <base number>'.
#  (Source: Czech National Bank, Decree No. 169/2011 Coll.)
function _iban_nationalchecksum_implementation_cz($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $prefix = substr($bban,4,6);
 $base = substr($bban,10,10);
 $expected_prefix_checkdigit = _iban_nationalchecksum_implementation_cz_helper(substr($prefix,0,5),array(10,5,8,4,2));
 $expected_base_checkdigit = _iban_nationalchecksum_implementation_cz_helper(substr($base,0,9),array(6,3,7,9,10,5,8,4,2));
 if($mode==='find') {
  return $expected_prefix_checkdigit . ' and ' . $expected_base_checkdigit;
 }
 # no valid check digit exists for this account number
 if($expected_prefix_checkdigit === '' || $expected_base_checkdigit === '') {
  return ($mode==='set') ? '' : false;
 }
 if($mode==='set') {
  $bban[9] = $expected_prefix_checkdigit;
  $bban[19] = $expected_base_checkdigit;
  return substr($iban,0,4) . $bban;
 }
 elseif($mode==='verify') {
  if(substr($iban,0,2) === 'CZ' && strlen(str_replace('0','',$base)) < 2) { return false; }
  return (substr($prefix,-1) === $expected_prefix_checkdigit && substr($base,-1) === $expected_base_checkdigit);
 }
}

# Calculate a Czech/Slovak MOD 11 check digit (the weight of the check digit itself is 1)
#  Returns '' (empty string) when the check digit would be 10, which is not allowed.
function _iban_nationalchecksum_implementation_cz_helper($digits,$weights) {
 $sum = 0;
 for($i=0;$i<strlen($digits);$i++) {
  $sum += $digits[$i] * $weights[$i];
 }
 $checkdigit = (11 - ($sum % 11)) % 11;
 if($checkdigit === 10) { return ''; }
 return (string)$checkdigit;
}

# Implement the national checksum for Slovak Republic (SK) IBAN
#  Same account number structure and check digits as the Czech Republic (CZ).
#  (Source: https://www.nbs.sk/_img/Documents/_Legislativa/_Vestnik/OPAT8-09.pdf)
function _iban_nationalchecksum_implementation_sk($iban,$mode) {
 return _iban_nationalchecksum_implementation_cz($iban,$mode);
}

# Implement the national checksum for MOD97-10 countries
function _iban_nationalchecksum_implementation_mod97_10($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $bban = iban_get_bban_part($iban);
 $bban_less_checksum = substr($bban,0,strlen($bban)-2);
 $expected_nationalchecksum = _iso7064_mod97_10_generated($bban_less_checksum);
 if($mode=='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode=='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode=='verify') {
  return ($nationalchecksum == $expected_nationalchecksum);
 }
}

# Implement the national checksum for an Angola (AO) IBAN
#  The 21 digit NBA ends with 2 ISO 7064 MOD 97-10 check digits
#  (Source: Banco Nacional de Angola, Aviso n.º 06/2015)
function _iban_nationalchecksum_implementation_ao($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Bosnia and Herzegovina (BA) IBAN
#  The BBAN ends with 2 ISO 7064 MOD 97-10 check digits
#  (Source: Central Bank of Bosnia and Herzegovina, No. 06.06/440-7/07)
function _iban_nationalchecksum_implementation_ba($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Cape Verde (CV) IBAN
#  The 21 digit NIB ends with 2 ISO 7064 MOD 97-10 check digits, like Portugal
#  (Source: Banco de Cabo Verde, Instrução Técnica n.º 100/2001)
function _iban_nationalchecksum_implementation_cv($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Kosovo (XK) IBAN
#  The BBAN ends with 2 ISO 7064 MOD 97-10 check digits
#  (Source: Central Bank of the Republic of Kosovo, Regulation on Bank Account Standard Numbering System, 2015)
function _iban_nationalchecksum_implementation_xk($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Mozambique (MZ) IBAN
#  The 21 digit NIB ends with 2 ISO 7064 MOD 97-10 check digits, like Portugal
#  (NOTE: Structure from Banco de Moçambique Aviso n.º 18/GBM/2013; the check digits were verified on published IBANs)
function _iban_nationalchecksum_implementation_mz($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Sao Tome and Principe (ST) IBAN
#  The BBAN ends with 2 ISO 7064 MOD 97-10 check digits, like Portugal
#  (NOTE: No official BCSTP text found; verified with the SWIFT IBAN registry example)
function _iban_nationalchecksum_implementation_st($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for an Timor-Lest (TL) IBAN
#  (NOTE: Reverse engineered, but works on 2 different IBAN from official sources)
function _iban_nationalchecksum_implementation_tl($iban,$mode) {
 return _iban_nationalchecksum_implementation_mod97_10($iban,$mode);
}

# Implement the national checksum for a Poland (PL) IBAN
#  The 8th digit of the 8 digit bank sort code ('numer rozliczeniowy') is a check digit
#  over the first 7 digits (weights 3,9,7,1,3,9,7): (10 - (sum mod 10)) mod 10
#  (Source: NBP, Dziennik Urzędowy NBP 2025 poz. 29; ECBS TR201 v3.23, chapter Poland)
function _iban_nationalchecksum_implementation_pl($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $weights = array(3,9,7,1,3,9,7);
 $sum = 0;
 for($i=0;$i<7;$i++) {
  $sum += $bban[$i] * $weights[$i];
 }
 $expected_nationalchecksum = (string)((10 - ($sum % 10)) % 10);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Luhn Check
# (Credit: Adapted from @gajus' https://gist.github.com/troelskn/1287893#gistcomment-857491)
function _luhn($string) {
 $checksum='';
 foreach (str_split(strrev((string) $string)) as $i => $d) {
  $checksum .= $i %2 !== 0 ? $d * 2 : $d;
 }
 return array_sum(str_split($checksum)) % 10;
}

# Verhoeff checksum
# (Credit: Adapted from Semyon Velichko's code at https://en.wikibooks.org/wiki/Algorithm_Implementation/Checksums/Verhoeff_Algorithm#PHP)
function _verhoeff($input) {
 if((string)$input === '' || preg_match('/\D/',$input)) { return ''; } # reject non-numeric input
 $d = array(
       array(0,1,2,3,4,5,6,7,8,9),
       array(1,2,3,4,0,6,7,8,9,5),
       array(2,3,4,0,1,7,8,9,5,6),
       array(3,4,0,1,2,8,9,5,6,7),
       array(4,0,1,2,3,9,5,6,7,8),
       array(5,9,8,7,6,0,4,3,2,1),
       array(6,5,9,8,7,1,0,4,3,2),
       array(7,6,5,9,8,2,1,0,4,3),
       array(8,7,6,5,9,3,2,1,0,4),
       array(9,8,7,6,5,4,3,2,1,0)
      );
  $p = array(
        array(0,1,2,3,4,5,6,7,8,9),
        array(1,5,7,6,2,8,3,0,9,4),
        array(5,8,0,3,7,9,6,1,4,2),
        array(8,9,1,6,0,4,3,5,2,7),
        array(9,4,5,3,1,2,6,8,7,0),
        array(4,2,8,6,5,7,3,9,0,1),
        array(2,7,9,3,8,0,6,4,1,5),
        array(7,0,4,6,9,1,3,2,5,8)
       );
  $inv = array(0,4,3,2,1,5,6,7,8,9);
  $r = 0;
  foreach(array_reverse(str_split($input)) as $n => $N) {
   $r = $d[$r][$p[($n+1)%8][$N]];
  }
  return $inv[$r];
}

# Damm checksum
# (Credit: https://en.wikibooks.org/wiki/Algorithm_Implementation/Checksums/Damm_Algorithm#PHP)
function _damm($input) {
 if((string)$input === '' || preg_match('/\D/',$input)) { return ''; } # non-numeric input
 // from http://www.md-software.de/math/DAMM_Quasigruppen.txt
 $matrix = array(
                array(0, 3, 1, 7, 5, 9, 8, 6, 4, 2),
                array(7, 0, 9, 2, 1, 5, 4, 8, 6, 3),
                array(4, 2, 0, 6, 8, 7, 1, 3, 5, 9),
                array(1, 7, 5, 0, 9, 8, 3, 4, 2, 6),
                array(6, 1, 2, 3, 0, 4, 5, 9, 7, 8),
                array(3, 6, 7, 4, 2, 0, 9, 5, 8, 1),
                array(5, 8, 6, 9, 7, 2, 0, 1, 3, 4),
                array(8, 9, 4, 5, 3, 6, 2, 0, 1, 7),
                array(9, 4, 3, 8, 6, 1, 7, 2, 0, 5),
                array(2, 5, 8, 1, 4, 3, 6, 7, 9, 0),
           );
 $checksum = 0;
 for ($i=0; $i<strlen($input); $i++) {
  $character = substr($input,$i,1);
  $checksum = $matrix[$checksum][$character];
 }
 return $checksum;
}

# Implement the national checksum for a Finland (FI) IBAN
#  The last digit of the BBAN is a Luhn check digit over the first 13 digits
#  (Source: ECBS TR201 v3.23, chapter Finland)
function _iban_nationalchecksum_implementation_fi($iban,$mode) {
 $bban = iban_get_bban_part($iban);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 # the check digit makes the Luhn sum of the whole BBAN a multiple of 10
 $expected_nationalchecksum = (string)((10 - _luhn(substr($bban,0,-1) . '0')) % 10);
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum for an Aland Islands (AX) IBAN
#  Same as Finland (FI)
function _iban_nationalchecksum_implementation_ax($iban,$mode) {
 return _iban_nationalchecksum_implementation_fi($iban,$mode);
}

# Implement the national checksum for an Italian (IT) IBAN
function _iban_nationalchecksum_implementation_it($iban,$mode) {
 if($mode != 'set' && $mode != 'find' && $mode != 'verify') { return ''; } # blank value on return to distinguish from correct execution
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $bban = iban_get_bban_part($iban);
 $bban_less_checksum = substr($bban,1);
 $expected_nationalchecksum = _italian($bban_less_checksum);
 if($mode=='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode=='set') {
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode=='verify') {
  return (iban_get_nationalchecksum_part($iban) == $expected_nationalchecksum);
 }
}

# Implement the national checksum for an Iceland (IS) IBAN
#  The last 10 digits of the BBAN are the kennitala (national identification number)
#  of the account holder. Its 9th digit is a MOD 11 check digit over the first 8 digits
#  (weights 3,2,7,6,5,4,3,2): 11 - (sum mod 11), where 11 becomes 0. A kennitala that
#  would need check digit 10 does not exist.
#  (Source: ECBS TR201 v3.23, chapter Iceland)
function _iban_nationalchecksum_implementation_is($iban,$mode) {
 $kennitala = substr(iban_get_bban_part($iban),-10);
 $nationalchecksum = iban_get_nationalchecksum_part($iban);
 $weights = array(3,2,7,6,5,4,3,2);
 $sum = 0;
 for($i=0;$i<8;$i++) {
  $sum += $kennitala[$i] * $weights[$i];
 }
 $expected_nationalchecksum = (11 - ($sum % 11)) % 11;
 # a kennitala that would need check digit 10 does not exist
 $expected_nationalchecksum = ($expected_nationalchecksum === 10) ? '' : (string)$expected_nationalchecksum;
 if($mode==='find') {
  return $expected_nationalchecksum;
 }
 elseif($mode==='set') {
  if($expected_nationalchecksum === '') { return ''; }
  return _iban_nationalchecksum_set($iban,$expected_nationalchecksum);
 }
 elseif($mode==='verify') {
  if($expected_nationalchecksum === '') { return false; }
  return ($nationalchecksum === $expected_nationalchecksum);
 }
}

# Implement the national checksum for a San Marino (SM) IBAN
function _iban_nationalchecksum_implementation_sm($iban,$mode) {
  // San Marino adheres to Italian rules.
  return _iban_nationalchecksum_implementation_it($iban,$mode);
}

# Italian (and San Marino's) checksum
# (Credit: Translated by Francesco Zanoni from http://community.visual-basic.it/lucianob/archive/2004/12/26/2464.aspx)
# (Source: European Commettee of Banking Standards' Register of European Account Numbers (TR201 V3.23 — FEBRUARY 2007), 
#          available at URL http://www.cnb.cz/cs/platebni_styk/iban/download/TR201.pdf)
function _italian($input)
{
  $digits = str_split('0123456789');
  $letters = str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ-. ');
  $lengthOfBbanWithoutChecksum = 22;
  $divisor = 26;
  $evenList = array(0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28);
  $oddList = array(1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23, 27, 28, 26);

  // Character value computation
  $sum = 0;

  for ($k = 0; $k < $lengthOfBbanWithoutChecksum; $k++) {

    $i = array_search($input[$k], $digits);
    if ($i === false) {
      $i = array_search($input[$k], $letters);
    }

    // In case of wrong characters,
    // an unallowed checksum value is returned.
    if ($i === false) {
      return '';
    }

    $sum += (($k % 2) == 0 ? $oddList[$i] : $evenList[$i]);

  }

  return $letters[$sum % $divisor];
}


# Internal proxy function to access national checksum implementations
#  $iban = IBAN to work with (length and country must be valid, IBAN checksum and national checksum may be incorrect)
#  $mode = 'find', 'set', or 'verify'
#    - In 'find' mode, the correct national checksum for $iban is returned.
#    - In 'set' mode, a (possibly) modified version of $iban with the national checksum corrected is returned.
#    - In 'verify' mode, the checksum within $iban is compared to correctly calculated value, and true or false is returned.
#  If a national checksum algorithm does not exist or remains unimplemented for this country, or the supplied $iban or $mode is invalid, '' is returned.
#  (NOTE: We cannot collapse 'verify' mode and implement here via simple string comparison between 'find' mode output and the nationalchecksum part,
#         because some countries have systems which do not map to this approach, for example the Netherlands has no checksum part yet an algorithm exists)
function _iban_nationalchecksum_implementation($iban,$mode) {
 if($mode !== 'set' && $mode !== 'find' && $mode !== 'verify') { return ''; } #  blank value on return to distinguish from correct execution
 $iban = iban_to_machine_format($iban);
 $country = substr($iban,0,2);
 # most countries have no national checksum implementation: check this first
 $function_name = '_iban_nationalchecksum_implementation_' . strtolower($country);
 if(!function_exists($function_name)) { return ''; }
 if(strlen($iban) !== (int)iban_country_get_iban_length($country)) { return ''; }
 # the BBAN must match the country format, otherwise the national checksum functions get
 # unexpected characters (a TypeError on PHP 8, or a letter silently counted as a digit)
 $bban_format_regex = iban_country_get_bban_format_regex($country);
 if((string)$bban_format_regex === '' || !preg_match('/'.$bban_format_regex.'/',substr($iban,4))) { return ''; }
 return $function_name($iban,$mode);
}

?>
