# Running native enum examples

[Documentation index](../README.md) · [Main README](../../README.md)

The examples use directory-based `Examples\...` namespaces and are available in the linked source revision, not in the Composer dist archive. To run them, use a Git checkout of the corresponding version and run `composer install` first. Run each script independently with assertions enabled:

```bash
php -d zend.assertions=1 examples/NativeExtension/Presentation/OrderStatus.php
php -d zend.assertions=1 examples/NativeExtension/Composition/OrderStatusBadge.php
php -d zend.assertions=1 examples/NativeExtension/Composite/EnumComposite.php
php -d zend.assertions=1 examples/NativeExtension/Composite/OrderState.php
php -d zend.assertions=1 examples/NativeExtension/Composite/ConstructionPolicies.php
php -d zend.assertions=1 examples/NativeExtension/Composite/MealOrder.php
php -d zend.assertions=1 examples/NativeExtension/Composite/RewardCombination.php
php -d zend.assertions=1 examples/NativeExtension/Composite/ProductConfiguration.php
php -d zend.assertions=1 examples/NativeExtension/Composite/ApprovalFlow.php
php -d zend.assertions=1 examples/NativeExtension/Composite/CombatGameCombo.php
php -d zend.assertions=1 examples/NativeExtension/Composite/InspectionPlan.php
php -d zend.assertions=1 examples/NativeExtension/Composite/ProcessingPipeline.php
php -d zend.assertions=1 examples/NativeExtension/Composite/VerificationPlan.php
php -d zend.assertions=1 examples/NativeExtension/Composite/CustomerBehavior.php
php -d zend.assertions=1 examples/NativeExtension/Composite/TourPattern.php
php -d zend.assertions=1 examples/NativeExtension/Composite/PromotionCombination.php
php -d zend.assertions=1 examples/NativeExtension/Composite/MahjongHand.php
php -d zend.assertions=1 examples/NativeExtension/Composite/IncidentPattern.php
php -d zend.assertions=1 examples/NativeExtension/Composite/PaymentRecovery.php
php -d zend.assertions=1 examples/NativeExtension/Composite/TravelPackage.php
php -d zend.assertions=1 examples/NativeExtension/Composite/CharacterBuild.php
php -d zend.assertions=1 examples/NativeExtension/Composite/MusicArrangement.php
php -d zend.assertions=1 examples/NativeExtension/External/PaymentStatus.php
php -d zend.assertions=1 examples/NativeExtension/Inheritance/Permission.php
php -d zend.assertions=1 examples/NativeExtension/Strategies/AirmailPostage.php
php -d zend.assertions=1 examples/NativeExtension/Strategies/AirmailPostageByFactory.php
php -d zend.assertions=1 examples/NativeExtension/Strategies/AirmailPostageByType.php
php -d zend.assertions=1 examples/NativeExtension/Strategies/AirmailPostageByEnum.php
php -d zend.assertions=1 examples/NativeExtension/Backed/Currency.php
php -d zend.assertions=1 examples/NativeExtension/Backed/ByteUnit.php
php -d zend.assertions=1 examples/NativeExtension/Collections/FilePermission.php
php -d zend.assertions=1 examples/NativeTraits/Collections/EnumCollections.php
php -d zend.assertions=1 examples/NativeTraits/Collections/FilePermission.php
php -d zend.assertions=1 examples/NativeTraits/UseTrait/JoinsEnumValues.php
```

For Docker, see [Docker development](docker.md). For class-based examples, see [README-ClassBased.md](../../README-ClassBased.md).
