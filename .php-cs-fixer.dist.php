<?php declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

/**
 * Vlastní konvence projektu (ne PSR-12):
 *   - 3 mezery odsazení
 *   - if($x){ bez mezer
 *   - :ReturnType s mezerou před dvojtečkou
 *   - implements na novém řádku
 *
 * CS Fixer kontroluje pouze bezpečná, nekonfliktní pravidla.
 */
return (new Config())
   ->setLineEnding("\n")
   ->setRiskyAllowed(false)
   ->setRules([
      // Kódování souboru
      'encoding'                    => true,

      // Whitespace
      'no_trailing_whitespace'      => true,
      'no_whitespace_in_blank_line' => true,
      'single_blank_line_at_eof'    => true,
      'line_ending'                 => true,

      // Importy
      'no_unused_imports'           => true,
      'no_leading_import_slash'     => true,
      'ordered_imports'             => ['sort_algorithm' => 'alpha'],
      'single_import_per_statement' => true,

      // Klíčová slova a operátory
      'lowercase_keywords'          => true,
      'lowercase_cast'              => true,
      'no_short_bool_cast'          => true,
   ])
   ->setFinder(
      (new Finder())
         ->in(__DIR__)
         ->exclude(['vendor', 'coverage'])
   )
;
