@flowEntities
Feature: Change node aggregate name

  # @todo: remove once sites are identified by node aggregate id instead of node name
  As a user of the Neos, if I change the name of the site node, I expect frontend routing to still work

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
      | nodeAggregateId        | nodeName | parentNodeAggregateId  | nodeTypeName       | initialPropertyValues              |
      | shernode-homes         | site     | lady-eleonode-rootford | Neos.Neos:Site     | {}                                 |
      | sir-david-nodenborough |          | shernode-homes         | Neos.Neos:Document | {"uriPathSegment": "nodenborough"} |
      | nody-mc-nodeface       |          | sir-david-nodenborough | Neos.Neos:Document | {"uriPathSegment": "nody"}         |
      | nodeward-nodington-iii |          | shernode-homes         | Neos.Neos:Document | {"uriPathSegment": "nodington"}     |

    And a site exists for node name "site"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sites:
          'site':
            preset: default
            uriPathSuffix: ''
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
    """

  Scenario: Rename the site node and check routing

    When the command ChangeNodeAggregateName is executed with payload:
      | Key             | Value       |
      | workspaceName   | "live" |
      | nodeAggregateId | "shernode-homes"         |
      | newNodeName     | "other-site" |

    And a site exists for node name "other-site"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sites:
          'other-site':
            preset: default
            uriPathSuffix: ''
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
    """

    When I am in dimension space point {"example":"general"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"source"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"spec"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'

    When I am in dimension space point {"example":"peer"}
    And the node "shernode-homes" in dimension '{"example":"general"}' should resolve to URL "/general/"
    And the URL "/general/" should match the node "shernode-homes" in dimension '{"example":"general"}'
    And the node "sir-david-nodenborough" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough"
    And the URL "/general/nodenborough" should match the node "sir-david-nodenborough" in dimension '{"example":"general"}'
    And the node "nody-mc-nodeface" in dimension '{"example":"general"}' should resolve to URL "/general/nodenborough/nody"
    And the URL "/general/nodenborough/nody" should match the node "nody-mc-nodeface" in dimension '{"example":"general"}'
    And the node "nodeward-nodington-iii" in dimension '{"example":"general"}' should resolve to URL "/general/nodington"
    And the URL "/general/nodington" should match the node "nodeward-nodington-iii" in dimension '{"example":"general"}'
