<?php declare(strict_types=1);

namespace Axis;

use Axis\Attribute\FromBody;
use Axis\Attribute\FromHeader;
use Axis\Attribute\FromQuery;
use Axis\Attribute\FromRoute;
use Axis\Attribute\Validate;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

final class HandlerResolver
{

   /** @var array<class-string, ReflectionClass<object>> */
   private static array $reflectionCache = [];

   /**
    * @param class-string $class
    * @return ReflectionClass<object>
    */
   public static function getReflection(string $class) :ReflectionClass {
      return self::$reflectionCache[$class] ??= new ReflectionClass($class);
   }

   /**
    * Vytvoří instanci handleru, naváže a validuje vstupy přes From* atributy.
    *
    * @param class-string $handlerClass
    * @param list<string> $routeValues Pozicové hodnoty z URL segmentů
    */
   public static function resolve(
      string $handlerClass,
      Request $request,
      array $routeValues,
   ) :HandlerInterface|Response {
      $handler = new $handlerClass();
      $reflection = self::getReflection($handlerClass);

      $properties = $reflection->getProperties(ReflectionProperty::IS_PUBLIC);
      $errors = [];

      $fromRouteProps = array_values(array_filter(
         $properties,
         fn(ReflectionProperty $p) => $p->getAttributes(FromRoute::class) !== [],
      ));

      if(count($fromRouteProps) !== count($routeValues)){
         throw new \LogicException(sprintf(
            'Handler %s má %d #[FromRoute] properties, ale Router předal %d routeValues.',
            $handlerClass,
            count($fromRouteProps),
            count($routeValues),
         ));
      }

      foreach($fromRouteProps as $index => $property){
         $raw = $routeValues[$index];
         $name = $property->getName();
         $type = $property->getType();

         if(!$type instanceof ReflectionNamedType){
            $property->setValue($handler, $raw);
            continue;
         }

         try {
            $coerced = self::coerce($raw, $type);
            $property->setValue($handler, $coerced);
            $validateAttr = $property->getAttributes(Validate::class)[0] ?? null;
            if($validateAttr !== null){
               $error = self::validateValue($coerced, $validateAttr->newInstance(), $name);
               if($error !== null) $errors[$name] = $error;
            }
         } catch(\InvalidArgumentException){
            $errors[$name] = "Hodnota '$raw' nelze převést na {$type->getName()}.";
         }
      }

      $fromQueryProps = array_filter(
         $properties,
         fn(ReflectionProperty $p) => $p->getAttributes(FromQuery::class) !== [],
      );

      foreach($fromQueryProps as $property){
         $name = $property->getName();
         self::bindProperty($handler, $property, $request->getQuery($name), "Query parametr '$name'", $errors);
      }

      $fromHeaderProps = array_filter(
         $properties,
         fn(ReflectionProperty $p) => $p->getAttributes(FromHeader::class) !== [],
      );

      foreach($fromHeaderProps as $property){
         $name = $property->getName();
         $attr = $property->getAttributes(FromHeader::class)[0]->newInstance();
         $headerName = $attr->name ?? $name;
         self::bindProperty($handler, $property, $request->getHeader($headerName), "Hlavička '$headerName'", $errors);
      }

      $fromBodyProps = array_filter(
         $properties,
         fn(ReflectionProperty $p) => $p->getAttributes(FromBody::class) !== [],
      );

      if($fromBodyProps !== []){
         $contentType = $request->getContentType();
         $isJson = str_contains($contentType, 'application/json');
         $isForm = str_contains($contentType, 'application/x-www-form-urlencoded')
            || str_contains($contentType, 'multipart/form-data');

         if(!$isJson && !$isForm){
            return Response::error(
               'UNSUPPORTED_MEDIA_TYPE',
               'Očekáván Content-Type: application/json nebo application/x-www-form-urlencoded.',
               415,
            );
         }

         if($isJson && $request->hasJsonParseError()){
            return Response::error('INVALID_JSON', 'Tělo requestu obsahuje neplatný JSON.', 400);
         }

         $body = $request->getBody();

         foreach($fromBodyProps as $property){
            $name = $property->getName();
            self::bindProperty($handler, $property, $body[$name] ?? null, "Body parametr '$name'", $errors);
         }
      }

      if($errors !== []){
         return Response::validationError($errors);
      }

      assert($handler instanceof HandlerInterface);

      return $handler;
   }

   /**
    * Naváže jednu property z libovolného zdroje (query, header, body).
    * Sdílená logika: required check → coerce → validate.
    *
    * @param array<string, string> $errors
    */
   private static function bindProperty(
      object $handler,
      ReflectionProperty $property,
      mixed $raw,
      string $label,
      array &$errors,
   ) :void {
      $name = $property->getName();

      if($raw === null){
         if(!$property->hasDefaultValue()){
            $errors[$name] = "$label je povinný.";
         }
         return;
      }

      $type = $property->getType();

      if(!$type instanceof ReflectionNamedType){
         $property->setValue($handler, $raw);
         return;
      }

      try {
         $coerced = self::coerce($raw, $type);
         $property->setValue($handler, $coerced);
         $validateAttr = $property->getAttributes(Validate::class)[0] ?? null;
         if($validateAttr !== null){
            $error = self::validateValue($coerced, $validateAttr->newInstance(), $name);
            if($error !== null) $errors[$name] = $error;
         }
      } catch(\InvalidArgumentException){
         $errors[$name] = "$label nelze převést na {$type->getName()}.";
      }
   }

   private static function validateValue(mixed $value, Validate $rule, string $name) :?string {
      if($value === null) return null;

      if(is_string($value)){
         if($rule->min !== null && mb_strlen($value) < $rule->min)
            return "Pole '$name' musí mít alespoň {$rule->min} znaků.";
         if($rule->max !== null && mb_strlen($value) > $rule->max)
            return "Pole '$name' může mít nejvýše {$rule->max} znaků.";
         if($rule->email && !filter_var($value, FILTER_VALIDATE_EMAIL))
            return "Pole '$name' musí být platná e-mailová adresa.";
         if($rule->pattern !== null && !preg_match($rule->pattern, $value))
            return "Pole '$name' nesplňuje požadovaný formát.";
      }

      if(is_int($value) || is_float($value)){
         if($rule->min !== null && $value < $rule->min)
            return "Pole '$name' musí být alespoň {$rule->min}.";
         if($rule->max !== null && $value > $rule->max)
            return "Pole '$name' může být nejvýše {$rule->max}.";
      }

      return null;
   }

   private static function coerce(mixed $value, ReflectionNamedType $type) :mixed {
      return match($type->getName()){
         'int' => self::toInt($value),
         'float' => self::toFloat($value),
         'bool' => self::toBool($value),
         'string' => (string) $value,
         default => $value,
      };
   }

   private static function toInt(mixed $value) :int {
      $result = filter_var($value, FILTER_VALIDATE_INT);

      if($result === false){
         throw new \InvalidArgumentException("Nelze převést na int: $value");
      }

      return $result;
   }

   private static function toFloat(mixed $value) :float {
      $result = filter_var($value, FILTER_VALIDATE_FLOAT);

      if($result === false){
         throw new \InvalidArgumentException("Nelze převést na float: $value");
      }

      return $result;
   }

   private static function toBool(mixed $value) :bool {
      $result = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

      if($result === null){
         throw new \InvalidArgumentException("Nelze převést na bool: $value");
      }

      return $result;
   }

}
