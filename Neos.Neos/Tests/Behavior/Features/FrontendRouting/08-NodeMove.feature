@flowEntities
Feature: Move a node aggregate

  As a user of the Neos, if I move a (document) node, I expect frontend routing to still work

  Background:
    Given using the following content dimensions:
      | Identifier | Values                      | Generalizations                      |
      | example    | general, source, spec, peer | spec->source->general, peer->general |
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document':
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Site':
      superTypes:
        'Neos.Neos:Document': true
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {"example":"general"}

    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                         |
      | nodeAggregateId | "lady-eleonode-rootford"      |
      | nodeTypeName    | "Neos.ContentRepository:Root" |
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | nodeName  | parentNodeAggregateId  | nodeTypeName       | initialPropertyValues              |
      | shernode-homes         | site      | lady-eleonode-rootford | Neos.Neos:Site     | {}                                 |
      | sir-david-nodenborough |           | shernode-homes         | Neos.Neos:Document | {"uriPathSegment": "nodenborough"} |
      | nody-mc-nodeface       |           | sir-david-nodenborough | Neos.Neos:Document | {"uriPathSegment": "nody"}         |
      | nodeward-nodington-iii |           | shernode-homes         | Neos.Neos:Document | {"uriPathSegment": "nodington"}    |
      | james-nodiarty         | dark-site | lady-eleonode-rootford | Neos.Neos:Site     | {}                                 |

    And a site exists for node name "site" and domain "http://shernode"
    And a site exists for node name "dark-site" and domain "http://nodiarty"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sitePresets:
          'default':
            contentDimensions:
              resolver:
                factoryClassName: Neos\Neos\FrontendRouting\DimensionResolution\Resolver\UriPathResolverFactory
                options:
                  segments:
                    -
                      dimensionIdentifier: example
                      dimensionValueMapping:
                        general: general
                        source: source
                        spec: spec
                        peer: peer
        sites:
          'site':
            preset: default
            uriPathSuffix: ''
          'dark-site':
            preset: default
            uriPathSuffix: ''
    """

  Scenario: Move a document from a site to another - using the scatter strategy

    When the command MoveNodeAggregate is executed with payload:
      | Key                          | Value                    |
      | nodeAggregateId              | "sir-david-nodenborough" |
      | dimensionSpacePoint          | {"example": "source"}    |
      | relationDistributionStrategy | "scatter"                |
      | newParentNodeAggregateId     | "james-nodiarty"         |

    When I am on URL "http://shernode"
    And I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "http://shernode/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "http://shernode/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "http://shernode/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "http://shernode/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "/source/"
    And the URL "http://shernode/source/" should match the node "shernode-homes" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough"
    And no node should match URL "http://shernode/source/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough/nody"
    And no node should match URL "http://shernode/source/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "/source/nodington"
    And the URL "http://shernode/source/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"source"}'

    When I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "/spec/"
    And the URL "http://shernode/spec/" should match the node "shernode-homes" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough"
    And the URL "http://shernode/spec/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"spec"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough/nody"
    And the URL "http://shernode/spec/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"spec"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodington"
    And the URL "http://shernode/spec/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"spec"}'

    When I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "/peer/"
    And the URL "http://shernode/peer/" should match the node "shernode-homes" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough"
    And the URL "http://shernode/peer/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"peer"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough/nody"
    And the URL "http://shernode/peer/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"peer"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodington"
    And the URL "http://shernode/peer/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"peer"}'


    When I am on URL "http://nodiarty"

    And I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/"
    And the URL "http://nodiarty/general/" should match the node "james-nodiarty" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodenborough"
    And no node should match URL "http://nodiarty/general/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodenborough/nody"
    And no node should match URL "http://nodiarty/general/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodington"
    And no node should match URL "http://nodiarty/general/nodington"

    And I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/"
    And the URL "http://nodiarty/source/" should match the node "james-nodiarty" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough"
    And the URL "http://nodiarty/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"source"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough/nody"
    And the URL "http://nodiarty/source/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"source"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/nodington"
    And no node should match URL "http://nodiarty/source/nodington"

    And I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/"
    And the URL "http://nodiarty/spec/" should match the node "james-nodiarty" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/nodenborough"
    And no node should match URL "http://nodiarty/spec/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/nodenborough/nody"
    And no node should match URL "http://nodiarty/spec/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/nodington"
    And no node should match URL "http://nodiarty/spec/nodington"

    And I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/"
    And the URL "http://nodiarty/peer/" should match the node "james-nodiarty" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodenborough"
    And no node should match URL "http://nodiarty/peer/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodenborough/nody"
    And no node should match URL "http://nodiarty/peer/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodington"
    And no node should match URL "http://nodiarty/peer/nodington"


  Scenario: Move a document from a site to another - using the gatherSpecializations strategy

    When the command MoveNodeAggregate is executed with payload:
      | Key                          | Value                    |
      | nodeAggregateId              | "sir-david-nodenborough" |
      | dimensionSpacePoint          | {"example": "source"}    |
      | relationDistributionStrategy | "gatherSpecializations"  |
      | newParentNodeAggregateId     | "james-nodiarty"         |

    When I am on URL "http://shernode"
    And I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "http://shernode/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "http://shernode/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "http://shernode/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "http://shernode/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "/source/"
    And the URL "http://shernode/source/" should match the node "shernode-homes" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough"
    And no node should match URL "http://shernode/source/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough/nody"
    And no node should match URL "http://shernode/source/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "/source/nodington"
    And the URL "http://shernode/source/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"source"}'

    When I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "/spec/"
    And the URL "http://shernode/spec/" should match the node "shernode-homes" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "http://nodiarty/spec/nodenborough"
    And no node should match URL "http://shernode/spec/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "http://nodiarty/spec/nodenborough/nody"
    And no node should match URL "http://shernode/spec/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodington"
    And the URL "http://shernode/spec/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"spec"}'

    When I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "/peer/"
    And the URL "http://shernode/peer/" should match the node "shernode-homes" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough"
    And the URL "http://shernode/peer/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"peer"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough/nody"
    And the URL "http://shernode/peer/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"peer"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodington"
    And the URL "http://shernode/peer/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"peer"}'


    When I am on URL "http://nodiarty"

    And I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/"
    And the URL "http://nodiarty/general/" should match the node "james-nodiarty" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodenborough"
    And no node should match URL "http://nodiarty/general/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodenborough/nody"
    And no node should match URL "http://nodiarty/general/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodington"
    And no node should match URL "http://nodiarty/general/nodington"

    And I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/"
    And the URL "http://nodiarty/source/" should match the node "james-nodiarty" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough"
    And the URL "http://nodiarty/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"source"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough/nody"
    And the URL "http://nodiarty/source/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"source"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/nodington"
    And no node should match URL "http://nodiarty/source/nodington"

    And I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/"
    And the URL "http://nodiarty/spec/" should match the node "james-nodiarty" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough"
    And the URL "http://nodiarty/spec/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"spec"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough/nody"
    And the URL "http://nodiarty/spec/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"spec"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/nodington"
    And no node should match URL "http://nodiarty/spec/nodington"

    And I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/"
    And the URL "http://nodiarty/peer/" should match the node "james-nodiarty" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodenborough"
    And no node should match URL "http://nodiarty/peer/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodenborough/nody"
    And no node should match URL "http://nodiarty/peer/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodington"
    And no node should match URL "http://nodiarty/peer/nodington"


  Scenario: Move a document from a site to another - using the gatherAll strategy

    When the command MoveNodeAggregate is executed with payload:
      | Key                          | Value                    |
      | nodeAggregateId              | "sir-david-nodenborough" |
      | dimensionSpacePoint          | {"example": "source"}    |
      | relationDistributionStrategy | "gatherAll"              |
      | newParentNodeAggregateId     | "james-nodiarty"         |

    When I am on URL "http://shernode"

    When I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "http://shernode/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "http://nodiarty/general/nodenborough"
    And no node should match URL "http://shernode/general/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "http://nodiarty/general/nodenborough/nody"
    And no node should match URL "http://shernode/general/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "http://shernode/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "/source/"
    And the URL "http://shernode/source/" should match the node "shernode-homes" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough"
    And no node should match URL "http://shernode/source/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "http://nodiarty/source/nodenborough/nody"
    And no node should match URL "http://shernode/source/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "/source/nodington"
    And the URL "http://shernode/source/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"source"}'

    When I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "/spec/"
    And the URL "http://shernode/spec/" should match the node "shernode-homes" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "http://nodiarty/spec/nodenborough"
    And no node should match URL "http://shernode/spec/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "http://nodiarty/spec/nodenborough/nody"
    And no node should match URL "http://shernode/spec/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodington"
    And the URL "http://shernode/spec/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"spec"}'

    When I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "/peer/"
    And the URL "http://shernode/peer/" should match the node "shernode-homes" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "http://nodiarty/peer/nodenborough"
    And no node should match URL "http://shernode/peer/nodenborough"
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "http://nodiarty/peer/nodenborough/nody"
    And no node should match URL "http://shernode/peer/nodenborough/nody"
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodington"
    And the URL "http://shernode/peer/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"peer"}'


    When I am on URL "http://nodiarty"

    And I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/"
    And the URL "http://nodiarty/general/" should match the node "james-nodiarty" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "http://nodiarty/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "http://nodiarty/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "http://shernode/general/nodington"
    And no node should match URL "http://nodiarty/general/nodington"

    And I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/"
    And the URL "http://nodiarty/source/" should match the node "james-nodiarty" in dimension '{"example":"source"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough"
    And the URL "http://nodiarty/source/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"source"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"source"}' should resolve to URL "/source/nodenborough/nody"
    And the URL "http://nodiarty/source/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"source"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"source"}' should resolve to URL "http://shernode/source/nodington"
    And no node should match URL "http://nodiarty/source/nodington"

    And I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/"
    And the URL "http://nodiarty/spec/" should match the node "james-nodiarty" in dimension '{"example":"spec"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough"
    And the URL "http://nodiarty/spec/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"spec"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"spec"}' should resolve to URL "/spec/nodenborough/nody"
    And the URL "http://nodiarty/spec/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"spec"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"spec"}' should resolve to URL "http://shernode/spec/nodington"
    And no node should match URL "http://nodiarty/spec/nodington"

    And I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/"
    And the URL "http://nodiarty/peer/" should match the node "james-nodiarty" in dimension '{"example":"peer"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough"
    And the URL "http://nodiarty/peer/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"peer"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"peer"}' should resolve to URL "/peer/nodenborough/nody"
    And the URL "http://nodiarty/peer/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"peer"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"peer"}' should resolve to URL "http://shernode/peer/nodington"
    And no node should match URL "http://nodiarty/peer/nodington"
