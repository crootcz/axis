<?php declare(strict_types=1);

namespace Axis\OpenApi;

use Axis\Attribute\FromBody;
use Axis\Attribute\FromQuery;
use Axis\Attribute\FromRoute;
use Axis\Attribute\Validate;
use Axis\HandlerResolver;
use ReflectionNamedType;
use ReflectionProperty;

final class Generator
{

   public function __construct(
      private readonly string $apiDir,
      private readonly string $prefix,
      private readonly string $title = 'API',
      private readonly string $version = '1.0.0',
   ) {}

   /** @return array<string, mixed> */
   public function generate() :array {
      $paths = [];

      $this->scanDir($this->apiDir, [], $paths);

      return [
         'openapi' => '3.0.3',
         'info'    => [
            'title'   => $this->title,
            'version' => $this->version,
         ],
         'paths' => $paths,
      ];
   }

   /**
    * @param list<string> $segments
    * @param array<string, mixed> $paths
    */
   private function scanDir(string $dir, array $segments, array &$paths) :void {
      $entries = scandir($dir);

      if($entries === false) return;

      foreach($entries as $entry){
         if($entry === '.' || $entry === '..') continue;

         $fullPath = $dir . '/' . $entry;

         if(is_dir($fullPath)){
            $isDynamic = str_starts_with($entry, '__');
            $pathSegment = $isDynamic ? ('{' . substr($entry, 2) . '}') : $entry;
            $this->scanDir($fullPath, [...$segments, $pathSegment], $paths);
            continue;
         }

         if(!str_ends_with($entry, '.php')) continue;

         $className = substr($entry, 0, -4);
         $httpMethods = ['Get', 'Post', 'Put', 'Patch', 'Delete'];
         $matchedMethod = null;

         foreach($httpMethods as $method){
            if(str_ends_with($className, $method)){
               $matchedMethod = strtolower($method);
               break;
            }
         }

         if($matchedMethod === null) continue;

         require_once $fullPath;

         $fqcn = 'Axis\\Api\\' . $className;

         if(!class_exists($fqcn)) continue;

         $path = '/' . $this->prefix . '/' . implode('/', $segments);
         $path = preg_replace('#/+#', '/', $path);

         $paths[$path][$matchedMethod] = $this->buildOperation($fqcn);
      }
   }

   /**
    * @return array<string, mixed>
    */
   private function buildOperation(string $fqcn) :array {
      /** @var class-string $fqcn */
      $reflection = HandlerResolver::getReflection($fqcn);
      $properties = $reflection->getProperties(ReflectionProperty::IS_PUBLIC);

      $parameters = [];
      $bodySchema = [];
      $requiredBody = [];

      foreach($properties as $property){
         $name = $property->getName();
         $validate = $this->getValidate($property);
         $schema = $this->buildSchema($property, $validate);

         if($property->getAttributes(FromRoute::class) !== []){
            $parameters[] = [
               'name'     => $name,
               'in'       => 'path',
               'required' => true,
               'schema'   => $schema,
            ];
            continue;
         }

         if($property->getAttributes(FromQuery::class) !== []){
            $param = [
               'name'   => $name,
               'in'     => 'query',
               'schema' => $schema,
            ];
            if(!$property->hasDefaultValue()){
               $param['required'] = true;
            }
            $parameters[] = $param;
            continue;
         }

         if($property->getAttributes(FromBody::class) !== []){
            $bodySchema[$name] = $schema;
            if(!$property->hasDefaultValue()){
               $requiredBody[] = $name;
            }
            continue;
         }
      }

      $operation = [
         'parameters' => $parameters,
         'responses'  => [
            '200' => ['description' => 'OK'],
            '400' => ['description' => 'Invalid JSON body'],
            '404' => ['description' => 'Not found'],
            '422' => ['description' => 'Validation error'],
         ],
      ];

      if($bodySchema !== []){
         $schema = ['type' => 'object', 'properties' => $bodySchema];
         if($requiredBody !== []){
            $schema['required'] = $requiredBody;
         }
         // requestBody required jen pokud existuje aspoň jeden povinný parametr
         $operation['requestBody'] = [
            'required' => $requiredBody !== [],
            'content'  => [
               'application/json'                  => ['schema' => $schema],
               'application/x-www-form-urlencoded' => ['schema' => $schema],
            ],
         ];
         $operation['responses']['415'] = ['description' => 'Unsupported media type'];
      }

      return $operation;
   }

   private function getValidate(ReflectionProperty $property) :?Validate {
      $attrs = $property->getAttributes(Validate::class);
      return $attrs !== [] ? $attrs[0]->newInstance() : null;
   }

   /** @return array<string, mixed> */
   private function buildSchema(ReflectionProperty $property, ?Validate $validate) :array {
      $type = $property->getType();
      $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'string';

      $schema = match($typeName){
         'int'   => ['type' => 'integer'],
         'float' => ['type' => 'number'],
         'bool'  => ['type' => 'boolean'],
         default => ['type' => 'string'],
      };

      if($validate === null) return $schema;

      if($typeName === 'string'){
         if($validate->min !== null) $schema['minLength'] = $validate->min;
         if($validate->max !== null) $schema['maxLength'] = $validate->max;
         if($validate->email) $schema['format'] = 'email';
         if($validate->pattern !== null) $schema['pattern'] = $validate->pattern;
      }

      if($typeName === 'int' || $typeName === 'float'){
         if($validate->min !== null) $schema['minimum'] = $validate->min;
         if($validate->max !== null) $schema['maximum'] = $validate->max;
      }

      return $schema;
   }

}
