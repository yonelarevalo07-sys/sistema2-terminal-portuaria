import * as THREE from '../three/three.module.min.js';

// Oleaje y reflexión planar de la escena. No requiere texturas remotas.
const vertexShader = `
  uniform float uTime;
  uniform mat4 uReflectionMatrix;
  varying vec3 vWorld;
  varying vec4 vReflection;
  float swell(vec2 p) {
    return .11*sin(dot(p,vec2(.11,.047))-uTime*.8)
      + .055*sin(dot(p,vec2(-.077,.15))+uTime*.62)
      + .025*sin(dot(p,vec2(.38,.26))-uTime*1.4);
  }
  void main() {
    vec4 world=modelMatrix*vec4(position,1.0);
    world.y+=swell(world.xz);
    vWorld=world.xyz;
    vReflection=uReflectionMatrix*world;
    gl_Position=projectionMatrix*viewMatrix*world;
  }
`;
const fragmentShader = `
  uniform float uTime;
  uniform sampler2D uReflection;
  uniform vec3 uDeepColor;
  uniform vec3 uShallowColor;
  uniform vec3 uSkyColor;
  uniform float uShore;
  uniform vec2 uHull;
  varying vec3 vWorld;
  varying vec4 vReflection;
  float hash(vec2 p) { return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453); }
  float noise(vec2 p) {
    vec2 i=floor(p),f=fract(p);f=f*f*(3.0-2.0*f);
    return mix(mix(hash(i),hash(i+vec2(1,0)),f.x),mix(hash(i+vec2(0,1)),hash(i+vec2(1,1)),f.x),f.y);
  }
  float ripple(vec2 p) {
    return noise(p*.8+vec2(uTime*.13,-uTime*.17))*.65
      + noise(p*2.7+vec2(-uTime*.21,uTime*.11))*.25;
  }
  void main() {
    vec2 p=vWorld.xz;
    vec2 slope=.11*vec2(.11,.047)*cos(dot(p,vec2(.11,.047))-uTime*.8)
      + .055*vec2(-.077,.15)*cos(dot(p,vec2(-.077,.15))+uTime*.62)
      + .025*vec2(.38,.26)*cos(dot(p,vec2(.38,.26))-uTime*1.4);
    float distanceToEye=length(cameraPosition-vWorld);
    float detail=1.0-smoothstep(90.0,700.0,distanceToEye);
    float micro=ripple(p);
    slope+=detail*.6*vec2(ripple(p+vec2(.16,0))-micro,ripple(p+vec2(0,.16))-micro);
    vec3 n=normalize(vec3(-slope.x,1.0,-slope.y));
    vec3 view=normalize(cameraPosition-vWorld);
    vec3 sun=normalize(vec3(-.5,.75,-.48));
    float facing=clamp(dot(n,view),0.0,1.0);
    float fresnel=.025+.975*pow(1.0-facing,5.0);
    vec3 reflectedDirection=reflect(-view,n);
    vec3 sky=mix(uSkyColor,vec3(.09,.22,.32),clamp(reflectedDirection.y,0.0,1.0));
    vec2 uv=vReflection.xy/vReflection.w;
    uv+=slope*.018;
    float valid=smoothstep(.0,.05,uv.x)*smoothstep(.0,.05,uv.y)
      *smoothstep(.0,.05,1.0-uv.x)*smoothstep(.0,.05,1.0-uv.y);
    vec3 reflection=texture2D(uReflection,clamp(uv,.002,.998)).rgb;
    reflection=mix(sky,reflection,valid);
    float variation=noise(p*.025);
    vec3 water=mix(uDeepColor,uShallowColor,.2+.18*variation);
    water*=.72+.28*max(dot(n,sun),0.0);
    vec3 color=mix(water,reflection,.16+.8*fresnel);
    float glint=pow(max(dot(reflect(-sun,n),view),0.0),150.0);
    float softGlint=pow(max(dot(reflect(-sun,n),view),0.0),26.0);
    color+=vec3(1.0,.87,.64)*(glint*1.6+softGlint*.05);
    float broken=.35+.65*smoothstep(-.5,.9,sin(p.x*.8+uTime)+sin(p.y*1.5-uTime*.7));
    float foam=exp(-abs(p.y-uShore)*2.5)*step(abs(p.x),215.0)*broken*.24;
    if(uHull.x>0.0) {
      float x=p.x/uHull.x;
      float bow=1.0-smoothstep(.29,.51,x);
      float stern=.67+.33*smoothstep(-.5,-.4,x);
      float beam=min(bow,stern)*uHull.y*.44;
      foam+=exp(-abs(abs(p.y)-beam)*3.0)*step(abs(x),.5)*broken*.23;
    }
    color=mix(color,vec3(.55,.71,.72),clamp(foam,0.0,.65));
    float fog=smoothstep(600.0,1900.0,distanceToEye);
    color=mix(color,uSkyColor,fog);
    gl_FragColor=vec4(color,1.0);
    #include <tonemapping_fragment>
    #include <colorspace_fragment>
  }
`;

export function crearAgua(escena, largo, ancho, z, { costa = true, buque = [0,0] } = {}) {
  const geometry=new THREE.PlaneGeometry(largo,ancho,128,96);
  geometry.rotateX(-Math.PI/2);
  const target=new THREE.WebGLRenderTarget(512,512,{depthBuffer:true});
  target.texture.generateMipmaps=false;
  const reflectionMatrix=new THREE.Matrix4();
  const uniforms={
    uTime:{value:0},uReflection:{value:target.texture},uReflectionMatrix:{value:reflectionMatrix},
    uDeepColor:{value:new THREE.Color('#0c3440')},uShallowColor:{value:new THREE.Color('#286167')},
    uSkyColor:{value:new THREE.Color('#b9c9d0')},uShore:{value:costa?-53.6:-100000},uHull:{value:new THREE.Vector2(...buque)},
  };
  const material=new THREE.ShaderMaterial({uniforms,vertexShader,fragmentShader,side:THREE.FrontSide});
  const mesh=new THREE.Mesh(geometry,material);mesh.position.set(0,-2.4,z);mesh.name='mar';
  mesh.frustumCulled=false;
  escena.add(mesh);
  const mirror=new THREE.PerspectiveCamera();
  const normal=new THREE.Vector3(0,1,0),world=new THREE.Vector3(),view=new THREE.Vector3(),look=new THREE.Vector3(),targetLook=new THREE.Vector3();
  const rotation=new THREE.Matrix4(),plane=new THREE.Plane(),clip=new THREE.Vector4(),q=new THREE.Vector4();
  let ultimaReflexion=-Infinity,ocupado=false;
  mesh.onBeforeRender=(renderer,scene,camera)=>{
    if(ocupado)return;
    const ahora=performance.now();
    // La ondulación se dibuja cada cuadro; la reflexión se renueva a 20 Hz.
    if(ahora-ultimaReflexion<50)return;
    ultimaReflexion=ahora;
    world.setFromMatrixPosition(mesh.matrixWorld);
    if(camera.position.y<=world.y)return;
    view.copy(world).sub(camera.position).reflect(normal).negate().add(world);
    rotation.extractRotation(camera.matrixWorld);
    look.set(0,0,-1).applyMatrix4(rotation).add(camera.position);
    targetLook.copy(world).sub(look).reflect(normal).negate().add(world);
    mirror.position.copy(view);
    mirror.up.set(0,1,0).applyMatrix4(rotation).reflect(normal);
    mirror.lookAt(targetLook);
    mirror.near=camera.near;mirror.far=camera.far;mirror.projectionMatrix.copy(camera.projectionMatrix);mirror.updateMatrixWorld();
    reflectionMatrix.set(.5,0,0,.5,0,.5,0,.5,0,0,.5,.5,0,0,0,1);
    reflectionMatrix.multiply(mirror.projectionMatrix).multiply(mirror.matrixWorldInverse);
    plane.setFromNormalAndCoplanarPoint(normal,world).applyMatrix4(mirror.matrixWorldInverse);
    clip.set(plane.normal.x,plane.normal.y,plane.normal.z,plane.constant);
    const p=mirror.projectionMatrix.elements;
    q.set((Math.sign(clip.x)+p[8])/p[0],(Math.sign(clip.y)+p[9])/p[5],-1,(1+p[10])/p[14]);
    clip.multiplyScalar(2/clip.dot(q));
    p[2]=clip.x;p[6]=clip.y;p[10]=clip.z+1-.002;p[14]=clip.w;
    const previo=renderer.getRenderTarget(),sombras=renderer.shadowMap.autoUpdate;
    ocupado=true;mesh.visible=false;renderer.shadowMap.autoUpdate=false;
    try {
      renderer.setRenderTarget(target);renderer.clear();renderer.render(scene,mirror);
    } finally {
      renderer.setRenderTarget(previo);renderer.shadowMap.autoUpdate=sombras;mesh.visible=true;ocupado=false;
    }
  };
  (escena.userData.animacionesAmbientales??=[]).push((dt,animar)=>{if(animar)uniforms.uTime.value+=dt;});
  (escena.userData.liberarRecursos??=[]).push(()=>{target.dispose();geometry.dispose();material.dispose();});
  return mesh;
}
